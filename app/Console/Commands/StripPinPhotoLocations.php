<?php

namespace App\Console\Commands;

use App\Models\Pin;
use App\Support\PinPhoto;
use Illuminate\Console\Command;
use Throwable;

class StripPinPhotoLocations extends Command
{
    protected $signature = 'pins:strip-photo-locations';

    protected $description = 'Remove location data from anonymous pin photos and stop serving them from /storage';

    public function handle(): int
    {
        $count = 0;

        Pin::query()
            ->where(function ($query): void {
                $query->whereNull('source')->orWhere('source', '');
            })
            ->whereNotNull('image_path')
            ->where('image_path', 'not like', 'notes/%')
            ->orderBy('id')
            ->each(function (Pin $pin) use (&$count): void {
                if (! $pin->isAnonymous()) {
                    return;
                }

                try {
                    if (PinPhoto::privatize($pin)) {
                        $count++;
                    }
                } catch (Throwable $exception) {
                    $this->warn('Pin '.$pin->id.' kept its file: '.$exception->getMessage());
                }
            });

        $this->info('Stripped location data from '.$count.' pin photos.');

        return self::SUCCESS;
    }
}
