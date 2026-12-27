<?php

namespace App\Support;

use App\Models\Pin;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class PinPhoto
{
    public static function storeUpload(UploadedFile $file): string
    {
        $bytes = self::withoutMetadata((string) file_get_contents($file->getRealPath()), $file->getRealPath());
        $name = (string) Str::uuid().'.jpg';
        Storage::disk('local')->put(self::localKey($name), $bytes);

        return 'notes/'.$name;
    }

    /**
     * Move a public anonymous photo off /storage and drop its embedded location.
     */
    public static function privatize(Pin $pin): bool
    {
        if (! $pin->isAnonymous() || ! is_string($pin->image_path) || $pin->image_path === '' || self::isPrivatePath($pin->image_path)) {
            return false;
        }

        if (! Storage::disk('public')->exists($pin->image_path)) {
            return false;
        }

        $old = $pin->image_path;
        $absolute = Storage::disk('public')->path($old);
        $bytes = self::withoutMetadata((string) Storage::disk('public')->get($old), $absolute);
        $name = (string) Str::uuid().'.jpg';
        Storage::disk('local')->put(self::localKey($name), $bytes);
        $pin->forceFill(['image_path' => 'notes/'.$name])->save();
        Storage::disk('public')->delete($old);

        return true;
    }

    public static function delete(?string $path): void
    {
        if (! is_string($path) || $path === '') {
            return;
        }

        if (self::isPrivatePath($path)) {
            Storage::disk('local')->delete(self::localKey(substr($path, strlen('notes/'))));

            return;
        }

        Storage::disk('public')->delete($path);
    }

    public static function response(Pin $pin): Response
    {
        if (! $pin->isAnonymous() || ! is_string($pin->image_path) || $pin->image_path === '') {
            abort(404);
        }

        // A hidden or expired note takes its photo with it. Staff can still open it.
        if (! auth()->check() && (! $pin->isPublic() || $pin->suppressed_at !== null)) {
            abort(404);
        }

        $bytes = self::read($pin->image_path);

        if (! is_string($bytes) || $bytes === '') {
            abort(404);
        }

        return response($bytes, 200, [
            'Content-Type' => self::mime($bytes),
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => auth()->check() ? 'private, no-store' : 'public, max-age=300',
        ]);
    }

    public static function isPrivatePath(string $path): bool
    {
        return str_starts_with($path, 'notes/');
    }

    public static function localKey(string $name): string
    {
        return 'pin-photos/'.$name;
    }

    private static function read(string $path): ?string
    {
        if (self::isPrivatePath($path)) {
            $key = self::localKey(substr($path, strlen('notes/')));

            return Storage::disk('local')->exists($key) ? Storage::disk('local')->get($key) : null;
        }

        return Storage::disk('public')->exists($path) ? Storage::disk('public')->get($path) : null;
    }

    private static function withoutMetadata(string $bytes, ?string $exifPath): string
    {
        if (! function_exists('imagecreatefromstring')) {
            throw new RuntimeException('GD is required to store a pin photo.');
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            throw new RuntimeException('The photo could not be read.');
        }

        $orientation = 1;

        if (is_string($exifPath) && $exifPath !== '' && function_exists('exif_read_data')) {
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

    private static function mime(string $bytes): string
    {
        return match (true) {
            str_starts_with($bytes, "\x89PNG") => 'image/png',
            str_starts_with($bytes, 'GIF8') => 'image/gif',
            str_starts_with($bytes, 'RIFF') && str_contains(substr($bytes, 0, 16), 'WEBP') => 'image/webp',
            default => 'image/jpeg',
        };
    }
}
