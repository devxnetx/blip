<?php

namespace App\Support;

/**
 * „Водопроводчикът | МЕНАР 2027 | Стара Загора“ is a name for a Facebook feed. Here the date and the city stand next
 * to the name, so the parts that only repeat them are left out: „Водопроводчикът, МЕНАР 2027“.
 * The saved name stays whole. The address of the page and the search for duplicates need it.
 */
class EventTitle
{
    private const DATE = '/(?<!\d)\d{1,2}(?:\s*[–—-]\s*\d{1,2})?(?:[.\/]\d{1,2}(?:[.\/]\d{2,4})?|\s+(?:януари|февруари|март|април|май|юни|юли|август|септември|октомври|ноември|декември)(?:\s+\d{4})?)(?:\s*г\.?)?(?!\d)/ui';

    public static function clean(string $title): string
    {
        $parts = preg_split('/\s*[|•]+\s*/u', $title) ?: [];

        if (count($parts) < 2) {
            return $title;
        }

        $kept = array_values(array_filter($parts, fn (string $part): bool => self::says($part)));

        if ($kept === []) {
            return $title;
        }

        // „Кой е още жив?“ has its own mark and needs no comma.
        return (string) preg_replace('/([?!….,:;]), /u', '$1 ', implode(', ', $kept));
    }

    /** False for a part that holds only a date, a city, or nothing. */
    private static function says(string $part): bool
    {
        static $cities = null;
        $cities ??= array_merge(
            array_column(MapCities::all(), 'name'),
            array_map(
                fn (array $city): string => preg_match('#/explore/(.+)-bulgaria/#', (string) ($city['url'] ?? ''), $match) === 1 ? str_replace('-', ' ', $match[1]) : 'bulgaria',
                (array) config('blip.facebook_cities', []),
            ),
        );
        $rest = preg_replace(self::DATE, ' ', $part);
        $rest = preg_replace('/(?<!\p{L})(?:'.implode('|', array_map(fn (string $name): string => preg_quote($name, '/'), $cities)).'|гр)(?!\p{L})/ui', ' ', (string) $rest);

        return preg_match('/[\p{L}\p{N}]/u', (string) $rest) === 1;
    }
}
