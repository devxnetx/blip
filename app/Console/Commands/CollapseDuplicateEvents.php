<?php

namespace App\Console\Commands;

use App\Services\DuplicateEvents;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class CollapseDuplicateEvents extends Command
{
    protected $signature = 'pins:collapse-duplicate-events';

    protected $description = 'Hide imported events that share a city, a name, and a start time';

    /**
     * @var list<string>
     */
    private array $importLocks = [
        'pins-import-sporten',
        'pins-import-eventibg',
        'pins-import-aktualnitenovini',
        'pins-import-kupibileti',
        'pins-import-bilet',
        'pins-import-facebook',
    ];

    public function handle(): int
    {
        if ($this->importIsRunning()) {
            $this->warn('An import is still running.');

            return self::SUCCESS;
        }

        $folded = DuplicateEvents::collapse();
        $hidden = 0;

        foreach ($folded as $group) {
            $hidden += count($group['hidden']);
            $this->line(sprintf(
                'Kept %d, hid %s. %s',
                $group['keeper']->id,
                implode(', ', $group['hidden']),
                $group['keeper']->message,
            ));
        }

        if ($folded === []) {
            $this->info('No duplicate events.');
        } else {
            $this->info(sprintf(
                'Hid %d duplicate %s across %d %s.',
                $hidden,
                $hidden === 1 ? 'pin' : 'pins',
                count($folded),
                count($folded) === 1 ? 'event' : 'events',
            ));
        }

        return self::SUCCESS;
    }

    private function importIsRunning(): bool
    {
        $held = [];

        foreach ($this->importLocks as $name) {
            $lock = Cache::lock($name, 10);

            if (! $lock->get()) {
                foreach ($held as $open) {
                    $open->release();
                }

                return true;
            }

            $held[] = $lock;
        }

        foreach ($held as $open) {
            $open->release();
        }

        return false;
    }
}
