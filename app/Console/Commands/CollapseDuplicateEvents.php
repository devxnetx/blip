<?php

namespace App\Console\Commands;

use App\Services\DuplicateEvents;
use App\Services\EventRuns;
use App\Services\EventSeries;
use Illuminate\Console\Command;

class CollapseDuplicateEvents extends Command
{
    protected $signature = 'pins:collapse-duplicate-events {--dry-run : Show the days of one event that would become one pin, and change nothing}';

    protected $description = 'Hide the second copy of an event that was read from two places, and make one pin from the days of one event';

    public function handle(): int
    {
        // An import that is running does not matter. It never opens a hidden pin again, and the next hour catches the rest.
        $dry = (bool) $this->option('dry-run');

        foreach (EventRuns::collapse($dry) as $run) {
            $this->line(sprintf('%s %d, hid %s. %s', $dry ? 'Would join days in' : 'Joined days in', $run['keeper']->id, implode(', ', $run['hidden']), $run['keeper']->message));
        }

        if ($dry) {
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

        $this->line(sprintf('%d events are on more than one date.', EventSeries::label()));

        return self::SUCCESS;
    }
}
