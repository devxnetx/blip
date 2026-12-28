<?php

namespace App\Console\Commands;

use App\Models\Pin;
use App\Support\PinPhoto;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MakePinThumbs extends Command
{
    protected $signature = 'pins:make-thumbs';

    protected $description = 'Make the small copy of every pin photo that has none, and delete the ones left without a photo';

    public function handle(): int
    {
        $made = 0;

        Pin::query()
            ->onMap()
            ->whereNotNull('image_path')
            ->select(['id', 'image_path'])
            ->chunkById(200, function ($pins) use (&$made): void {
                foreach ($pins as $pin) {
                    try {
                        $made += (int) PinPhoto::makeThumb($pin->image_path);
                    } catch (Throwable $error) {
                        // One broken photo must not stop the rest.
                        report($error);
                    }
                }
            });

        $this->info('Small photos made: '.$made.'. Deleted: '.$this->sweep().'.');

        return self::SUCCESS;
    }

    private function sweep(): int
    {
        $gone = 0;

        foreach ([['public', ''], ['local', 'pin-photos/']] as [$name, $folder]) {
            $disk = Storage::disk($name);

            foreach ($disk->allFiles($folder.'thumbs') as $thumb) {
                $source = $folder.substr($thumb, strlen($folder.'thumbs/'), -strlen('.webp'));

                // The first small copies were .jpg files.
                if (! str_ends_with($thumb, '.webp') || ! $disk->exists($source)) {
                    $disk->delete($thumb);
                    $gone++;
                }
            }
        }

        return $gone;
    }
}
