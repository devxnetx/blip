<?php

namespace App\Console\Commands;

use App\Services\DuplicateEvents;
use Illuminate\Console\Command;

class CollapseDuplicateEvents extends Command
{
    protected $signature = 'pins:collapse-duplicate-events';

    protected $description = 'Hide the second copy of an event that was read from two places';

    public function handle(): int
    {
        // An import that is running does not matter. It never opens a hidden pin again, and the next hour catches the rest.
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
}
