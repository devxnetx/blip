<?php

namespace App\Support;

use App\Models\Venue;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OinkVenues
{
    /**
     * @return array{created: int, updated: int, skipped: int}
     */
    public static function import(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('Venue file was not found.');
        }

        $rows = json_decode((string) file_get_contents($path), true);

        if (! is_array($rows)) {
            throw new RuntimeException('Venue file is not a list.');
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($rows, &$created, &$updated, &$skipped): void {
            $phones = Venue::query()->pluck('phone', 'oink_id');

            foreach ($rows as $row) {
                if (! is_array($row) || ! is_numeric($row['id'] ?? null) || self::text($row['name'] ?? null) === null || self::text($row['slug'] ?? null) === null) {
                    $skipped++;

                    continue;
                }

                $oinkId = (int) $row['id'];
                if (Venue::isClosedForever($row['operational_status'] ?? null, $row['hours'] ?? null)) {
                    Venue::query()->where('oink_id', $oinkId)->delete();
                    $skipped++;

                    continue;
                }
                $attributes = self::attributes($row, $phones[$oinkId] ?? null);
                $venue = Venue::query()->updateOrCreate(
                    ['oink_id' => $oinkId],
                    $attributes,
                );

                if ($venue->wasRecentlyCreated) {
                    $created++;
                } else {
                    $updated++;
                }
            }
        });

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    /**
     * A full number has more digits than the shortened one Oink shows in search.
     */
    public static function phone(?string $incoming, ?string $current): ?string
    {
        $incoming = self::text($incoming);
        $current = self::text($current);

        if ($current === null) {
            return $incoming;
        }

        if ($incoming === null) {
            return $current;
        }

        $incomingDigits = preg_replace('/\D/', '', $incoming) ?? '';
        $currentDigits = preg_replace('/\D/', '', $current) ?? '';

        if (strlen($incomingDigits) < strlen($currentDigits)) {
            return $current;
        }

        return $incoming;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function attributes(array $row, ?string $currentPhone): array
    {
        $slug = (string) self::text($row['slug'] ?? null);

        return [
            'name' => self::text($row['name'] ?? null),
            'slug' => $slug,
            'url' => self::text($row['url'] ?? null) ?? 'https://www.oink.bg/biz/'.$slug,
            'description' => self::text($row['description'] ?? null),
            'rating' => is_numeric($row['rating'] ?? null) ? $row['rating'] : null,
            'reviews_count' => (int) ($row['reviews'] ?? 0),
            'categories' => self::list($row['categories'] ?? null),
            'city' => self::text($row['city'] ?? null),
            'district' => self::text($row['district'] ?? null),
            'address' => self::text($row['address'] ?? null),
            'postal_code' => self::text($row['postal_code'] ?? null),
            'latitude' => is_numeric($row['latitude'] ?? null) ? $row['latitude'] : null,
            'longitude' => is_numeric($row['longitude'] ?? null) ? $row['longitude'] : null,
            'hours' => self::list($row['hours'] ?? null),
            'photos' => self::list($row['photos'] ?? null),
            'price_level' => self::text($row['price_level'] ?? null),
            'features' => self::list($row['features'] ?? null),
            'email' => self::text($row['email'] ?? null),
            'website' => self::text($row['website'] ?? null),
            'facebook' => self::text($row['facebook'] ?? null),
            'instagram' => self::text($row['instagram'] ?? null),
            'phone' => self::phone(is_string($row['phone'] ?? null) ? $row['phone'] : null, $currentPhone),
            'phone_type' => self::text($row['phone_type'] ?? null),
            'phone_visible' => array_key_exists('phone_visible', $row) ? (bool) $row['phone_visible'] : null,
            'claimed' => (bool) ($row['claimed'] ?? false),
            'operational_status' => self::object($row['operational_status'] ?? null),
            'ranking' => self::object($row['ranking'] ?? null),
            'ratings' => self::list($row['ratings'] ?? null),
        ];
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_is_list($value) ? $value : array_values($value);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function object(mixed $value): ?array
    {
        if (! is_array($value) || $value === [] || array_is_list($value)) {
            return null;
        }

        return $value;
    }
}
