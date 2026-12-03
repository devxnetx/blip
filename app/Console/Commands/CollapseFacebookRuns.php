<?php

namespace App\Console\Commands;

use App\Models\Pin;
use App\Services\FacebookEvents\Importer;
use App\Services\FacebookEvents\SameRun;
use Illuminate\Console\Command;

class CollapseFacebookRuns extends Command
{
    protected $signature = 'pins:collapse-facebook-runs {--dry-run : Print the folds without changing pins}';

    protected $description = 'Fold Facebook day-copies of one long event into a single pin';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $pins = Pin::query()->where('source', Importer::SOURCE)->get();
        $removed = 0;
        $runs = 0;

        foreach (SameRun::groups($pins) as $group) {
            $keeper = SameRun::keeper($group);
            $start = $group->map(fn (Pin $pin) => $pin->starts_at)->filter()->sort()->first();
            $end = $group->map(fn (Pin $pin) => $pin->expires_at)->filter()->sort()->last();

            if ($start !== null && $end !== null && ! $dry) {
                SameRun::cover($keeper, $start->copy(), $end->copy());
                $this->adoptImage($keeper, $group);
            }

            $ids = [];

            foreach ($group as $pin) {
                if ($pin->id === $keeper->id) {
                    continue;
                }

                $ids[] = $pin->id;

                if ($dry) {
                    $removed++;

                    continue;
                }

                $this->moveNotes($pin, $keeper);

                if ($pin->image_path !== null && $pin->image_path !== $keeper->image_path) {
                    $pin->deleteImage();
                }

                $pin->delete();
                $removed++;
            }

            $runs++;
            $this->line(sprintf(
                '%s %d, %s %s. %s',
                $dry ? 'Would keep' : 'Kept',
                $keeper->id,
                $dry ? 'remove' : 'removed',
                implode(', ', $ids),
                $keeper->message,
            ));
        }

        if ($runs === 0) {
            $this->info('No duplicated Facebook runs.');
        } else {
            $this->info(sprintf(
                '%s %d runs, %s %d pins.',
                $dry ? 'Would collapse' : 'Collapsed',
                $runs,
                $dry ? 'remove' : 'removed',
                $removed,
            ));
        }

        return self::SUCCESS;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Pin>  $group
     */
    private function adoptImage(Pin $keeper, $group): void
    {
        if ($keeper->image_path !== null) {
            return;
        }

        foreach ($group as $pin) {
            if ($pin->id === $keeper->id || $pin->image_path === null) {
                continue;
            }

            $keeper->forceFill(['image_path' => $pin->image_path])->save();

            return;
        }
    }

    private function moveNotes(Pin $from, Pin $keeper): void
    {
        foreach ($from->replies()->get() as $reply) {
            if ($keeper->replies()->where('device_hash', $reply->device_hash)->exists()) {
                $reply->delete();

                continue;
            }

            $reply->forceFill(['pin_id' => $keeper->id])->save();
        }

        foreach ($from->reports()->get() as $report) {
            if ($keeper->reports()->where('device_hash', $report->device_hash)->exists()) {
                $report->delete();

                continue;
            }

            $report->forceFill(['pin_id' => $keeper->id])->save();
        }
    }
}
