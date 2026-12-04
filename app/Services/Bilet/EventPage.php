<?php

namespace App\Services\Bilet;

use App\Services\SportenKalendar\NominatimGeocoder;
use App\Support\ShowLength;
use Illuminate\Support\Carbon;

class EventPage
{
    public static function parse(string $html, string $url, string $category): ?ParsedEvent
    {
        $event = null;

        foreach (self::nodes($html) as $node) {
            if (self::isEvent($node)) {
                $event = $node;
                break;
            }
        }

        if ($event === null || ! is_string($event['name'] ?? null) || ! is_string($event['startDate'] ?? null)) {
            return null;
        }

        try {
            $startsAt = Carbon::parse($event['startDate'])->utc();
        } catch (\Throwable) {
            return null;
        }

        $endsAt = $startsAt->copy()->addHours(3);

        if (is_string($event['endDate'] ?? null) && $event['endDate'] !== '') {
            try {
                $parsedEnd = Carbon::parse($event['endDate'])->utc();
                if ($parsedEnd->greaterThan($startsAt)) {
                    $endsAt = $parsedEnd;
                }
            } catch (\Throwable) {
                $endsAt = $startsAt->copy()->addHours(3);
            }
        }

        $endsAt = ShowLength::shortenPlaceholder($startsAt, $endsAt);

        if (self::cancelled($event)) {
            $endsAt = now()->subMinute();
        }

        $location = is_array($event['location'] ?? null) ? $event['location'] : [];
        $address = is_array($location['address'] ?? null) ? $location['address'] : [];
        $venue = is_string($location['name'] ?? null) ? self::clean($location['name']) : null;
        $city = is_string($address['addressLocality'] ?? null) ? self::clean($address['addressLocality']) : null;
        $street = is_string($address['streetAddress'] ?? null) ? self::clean($address['streetAddress']) : null;
        $slug = self::slug($url);

        if ($slug === '') {
            return null;
        }

        $title = self::clean((string) $event['name']);

        if ($title === null) {
            return null;
        }

        $mapped = in_array($category, ['sport', 'art', 'event'], true) ? $category : 'event';

        return new ParsedEvent(
            slug: $slug,
            title: mb_substr($title, 0, 80),
            startsAt: $startsAt,
            endsAt: $endsAt,
            url: 'https://bilet.bg/bg/events/'.$slug,
            category: $mapped,
            description: self::description(is_string($event['description'] ?? null) ? $event['description'] : null),
            imageUrl: self::image($event['image'] ?? null),
            venue: $venue,
            city: $city,
            address: self::addressLine($street, $city),
        );
    }

    /**
     * Event slugs linked from a search page. English pages are not read.
     *
     * @return list<string>
     */
    public static function eventSlugs(string $html): array
    {
        preg_match_all('#/bg/events/([a-z0-9-]+)#i', $html, $matches);
        $slugs = [];

        foreach ($matches[1] as $slug) {
            $slug = strtolower($slug);

            if ($slug !== '') {
                $slugs[$slug] = true;
            }
        }

        return array_keys($slugs);
    }

    /**
     * The "next page" link. A repeated page number is not a new page.
     */
    public static function nextPage(string $html, string $category, int $current): ?int
    {
        $pattern = '#<a\b[^>]*href="(?:https://(?:www\.)?bilet\.bg)?/bg/search/'
            .preg_quote($category, '#').'\?page=(\d+)"[^>]*>\s*Следваща страница\s*</a>#u';

        if (preg_match($pattern, $html, $match) !== 1) {
            return null;
        }

        $page = (int) $match[1];

        return $page > $current ? $page : null;
    }

    /**
     * Sport and art come from the search title. A concert stays an event.
     */
    public static function categoryFor(string $html, string $searchSlug): string
    {
        $title = '';

        if (preg_match('#<title>([^<]{0,200})</title>#i', $html, $match) === 1) {
            $title = html_entity_decode(trim($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $name = '';

        if (preg_match('/^(.+?)\s+-\s+Търсене/u', $title, $match) === 1) {
            $name = mb_strtolower(trim($match[1]));
        }

        if (str_starts_with($name, 'спорт')) {
            return 'sport';
        }

        if (preg_match('/^(театър|кино|филм|изложба|прожекция)/u', $name) === 1) {
            return 'art';
        }

        if (preg_match('/(?:^|-)sports?-\d+$/i', $searchSlug) === 1) {
            return 'sport';
        }

        if (preg_match('/(?:^|-)(?:theater|theatre|film)-\d+$/i', $searchSlug) === 1) {
            return 'art';
        }

        return 'event';
    }

    public static function prefer(string $current, string $incoming): string
    {
        $rank = ['event' => 1, 'art' => 2, 'sport' => 3];

        return ($rank[$incoming] ?? 0) > ($rank[$current] ?? 0) ? $incoming : $current;
    }

    /**
     * The street first, then the city. A neighbourhood word such as "Център" is not the city.
     */
    public static function addressLine(?string $street, ?string $city): ?string
    {
        $street = NominatimGeocoder::normalize((string) $street);
        $city = self::clean($city);

        if ($street === '' && $city === null) {
            return null;
        }

        $streets = [];
        $extras = [];

        foreach (preg_split('/\s*,\s*/u', $street) ?: [] as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            if (preg_match('/(?:^|\s)(?:ул\.|ул(?=\s)|улица|бул\.|бул(?=\s)|булевард|пл\.|пл(?=\s)|площад)\s*\S/ui', $part) === 1) {
                $streets[] = $part;

                continue;
            }

            if ($city !== null && mb_strtolower($part) === mb_strtolower($city)) {
                continue;
            }

            $extras[] = $part;
        }

        $chunks = $streets;

        if ($city !== null) {
            $chunks[] = $city;
        }

        foreach ($extras as $extra) {
            $chunks[] = $extra;
        }

        $line = implode(', ', $chunks);

        return $line === '' ? null : $line;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function nodes(string $html): array
    {
        preg_match_all('#<script[^>]*type="application/ld\+json"[^>]*>(.*?)</script>#si', $html, $matches);
        $nodes = [];

        foreach ($matches[1] as $raw) {
            $decoded = json_decode(html_entity_decode(trim($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);

            if (! is_array($decoded)) {
                continue;
            }

            foreach (self::flatten($decoded) as $node) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    /**
     * @param  array<mixed>  $decoded
     * @return list<array<string, mixed>>
     */
    private static function flatten(array $decoded): array
    {
        if (isset($decoded['@graph']) && is_array($decoded['@graph'])) {
            return array_values(array_filter($decoded['@graph'], 'is_array'));
        }

        if (array_is_list($decoded)) {
            return array_values(array_filter($decoded, 'is_array'));
        }

        return [$decoded];
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private static function isEvent(array $node): bool
    {
        $type = $node['@type'] ?? '';
        $types = is_array($type) ? $type : [$type];

        foreach ($types as $one) {
            if (is_string($one) && ($one === 'Event' || str_ends_with($one, 'Event'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private static function cancelled(array $event): bool
    {
        $status = $event['eventStatus'] ?? '';

        if (is_array($status)) {
            $status = implode(' ', array_map(strval(...), $status));
        }

        return is_string($status) && str_contains($status, 'Cancelled');
    }

    private static function description(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace("/[ \t]+/u", ' ', $text));
        $text = trim((string) preg_replace("/\n{3,}/u", "\n\n", $text));

        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, 5000);
    }

    private static function image(mixed $image): ?string
    {
        $candidates = is_array($image) ? $image : [$image];

        foreach ($candidates as $candidate) {
            if (! is_string($candidate)) {
                continue;
            }

            $host = parse_url($candidate, PHP_URL_HOST);
            $path = parse_url($candidate, PHP_URL_PATH) ?? '';

            if ($host === 'panel.bilet.bg' && preg_match('#^/media/events/[A-Za-z0-9._-]+\.(jpe?g|png|webp)$#', $path) === 1) {
                return $candidate;
            }
        }

        return null;
    }

    public static function slug(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        if (preg_match('#/bg/events/([a-z0-9-]+)/?$#i', $path, $match) !== 1) {
            return '';
        }

        return mb_substr(strtolower($match[1]), 0, 191);
    }

    private static function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $value === '' ? null : $value;
    }
}
