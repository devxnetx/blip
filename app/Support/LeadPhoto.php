<?php

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class LeadPhoto
{
    public static function store(UploadedFile $file): string
    {
        $bytes = self::jpeg((string) file_get_contents($file->getRealPath()), $file->getRealPath());
        $name = (string) Str::uuid().'.jpg';
        Storage::disk('public')->put('leads/'.$name, $bytes);

        return 'leads/'.$name;
    }

    public static function delete(?string $path): void
    {
        if (! is_string($path) || $path === '' || ! str_starts_with($path, 'leads/')) {
            return;
        }

        Storage::disk('public')->delete($path);
    }

    private static function jpeg(string $bytes, string $exifPath): string
    {
        if (! function_exists('imagecreatefromstring')) {
            throw new RuntimeException('GD is required to store a lead photo.');
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            throw new RuntimeException('The photo could not be read.');
        }

        $orientation = 1;

        if ($exifPath !== '' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($exifPath);
            if (is_array($exif) && isset($exif['Orientation'])) {
                $orientation = (int) $exif['Orientation'];
            }
        }

        $image = self::orient($image, $orientation);
        $image = self::flatten($image);
        ob_start();
        imagejpeg($image, null, 85);
        $jpeg = ob_get_clean();
        imagedestroy($image);

        if (! is_string($jpeg) || $jpeg === '') {
            throw new RuntimeException('The photo could not be saved.');
        }

        return $jpeg;
    }

    private static function orient(GdImage $image, int $orientation): GdImage
    {
        $turn = match ($orientation) {
            3 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };

        if ($turn !== 0) {
            $rotated = imagerotate($image, $turn, 0);
            imagedestroy($image);

            if ($rotated === false) {
                throw new RuntimeException('The photo could not be turned upright.');
            }

            $image = $rotated;
        }

        $flip = match ($orientation) {
            2, 5, 7 => IMG_FLIP_HORIZONTAL,
            4 => IMG_FLIP_VERTICAL,
            default => null,
        };

        if ($flip !== null) {
            imageflip($image, $flip);
        }

        return $image;
    }

    private static function flatten(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $flat = imagecreatetruecolor($width, $height);

        if ($flat === false) {
            return $image;
        }

        $white = imagecolorallocate($flat, 255, 255, 255);
        imagefilledrectangle($flat, 0, 0, $width, $height, $white === false ? 0 : $white);
        imagecopy($flat, $image, 0, 0, 0, 0, $width, $height);
        imagedestroy($image);

        return $flat;
    }
}
