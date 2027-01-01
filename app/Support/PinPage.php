<?php

namespace App\Support;

use App\Models\Pin;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class PinPage
{
    private const NO_HOUR = 'часът не е обявен';

    /**
     * How people type a city in Latin letters. The slug alone misses "sofia" and "haskovo".
     *
     * @var array<string, string>
     */
    private const LATIN = [
        'София' => 'sofia sofiq',
        'Стара Загора' => 'stara zagora',
        'Добрич' => 'dobrich',
        'Шумен' => 'shumen',
        'Хасково' => 'haskovo',
        'Ямбол' => 'yambol jambol',
        'Пазарджик' => 'pazardzhik pazardjik',
        'Велико Търново' => 'veliko tarnovo turnovo',
        'Враца' => 'vratsa vraca',
        'Ловеч' => 'lovech',
        'Кърджали' => 'kardzhali kurdzhali kardjali',
        'Кюстендил' => 'kyustendil kustendil',
        'Търговище' => 'targovishte turgovishte',
        'Смолян' => 'smolyan smolqn',
        'Казанлък' => 'kazanlak kazanluk',
    ];

    /**
     * @return list<array{name: string, slug: string, latitude: float, longitude: float, find: string}>
     */
    public static function directory(): array
    {
        return array_map(function (array $city): array {
            $slug = self::slug($city['name']);

            return [
                'name' => $city['name'],
                'slug' => $slug,
                'latitude' => (float) $city['latitude'],
                'longitude' => (float) $city['longitude'],
                'find' => mb_strtolower(trim($city['name'].' '.str_replace('-', ' ', $slug).' '.(self::LATIN[$city['name']] ?? ''))),
            ];
        }, MapCities::all());
    }

    /**
     * @param  list<array{name: string, slug: string, latitude: float, longitude: float, find: string}>  $cities
     * @return list<array{name: string, slug: string, latitude: float, longitude: float, find: string, count: int}>
     */
    public static function withCounts(array $cities): array
    {
        $counts = [];
        foreach (MapCities::counts() as $row) {
            $counts[$row['name']] = $row['count'];
        }

        return array_map(function (array $city) use ($counts): array {
            $city['count'] = $counts[$city['name']] ?? 0;

            return $city;
        }, $cities);
    }

    /**
     * @param  list<array{name: string, slug: string, latitude: float, longitude: float}>  $cities
     * @return array{name: string, slug: string, latitude: float, longitude: float, find?: string}|null
     */
    public static function cityBySlug(array $cities, string $slug): ?array
    {
        foreach ($cities as $city) {
            if ($city['slug'] === $slug) {
                return $city;
            }
        }

        return null;
    }

    /**
     * @param  list<array{name: string, slug: string, latitude: float, longitude: float}>  $cities
     * @return array{name: string, slug: string, latitude: float, longitude: float, meters: float}|null
     */
    public static function cityFor(Pin $pin, array $cities): ?array
    {
        if ($pin->latitude === null || $pin->longitude === null) {
            return null;
        }

        $best = null;
        $bestMeters = MapCities::RADIUS_METERS;

        foreach ($cities as $city) {
            $meters = Pin::metersBetween(
                (float) $pin->latitude,
                (float) $pin->longitude,
                (float) $city['latitude'],
                (float) $city['longitude'],
            );

            if ($meters < $bestMeters) {
                $bestMeters = $meters;
                $best = $city;
                $best['meters'] = $meters;
            }
        }

        return $best;
    }

    /**
     * The heading above a day of events: „Сега“, „Днес“, „Утре“, or „Петък, 2 януари“.
     */
    public static function dayLabel(Pin $pin): string
    {
        if ($pin->starts_at === null || $pin->starts_at->isPast()) {
            return 'Сега';
        }

        $day = $pin->starts_at->copy()->timezone('Europe/Sofia')->startOfDay();
        $today = now('Europe/Sofia')->startOfDay();

        return match ((int) round($today->diffInDays($day))) {
            0 => 'Днес',
            1 => 'Утре',
            default => Str::ucfirst($day->locale('bg')->translatedFormat('l, j F')),
        };
    }

    /**
     * The hour of an event that has not started, or how long a running one still lasts.
     */
    public static function hourLabel(Pin $pin): string
    {
        if ($pin->starts_at === null || $pin->starts_at->isPast()) {
            return self::whenLabel($pin);
        }

        $start = $pin->starts_at->copy()->timezone('Europe/Sofia');

        // Midnight means that the source gave no hour.
        if ($start->format('H:i') === '00:00') {
            return self::NO_HOUR;
        }

        return $start->isSameDay(now('Europe/Sofia'))
            ? $start->format('H:i').', '.self::whenLabel($pin)
            : $start->format('H:i');
    }

    /**
     * The first and the last day of an event, counted from today in Sofia. Today is 0.
     *
     * @return array{0: int, 1: int}
     */
    public static function dayRange(Pin $pin): array
    {
        $today = now('Europe/Sofia')->startOfDay();
        $from = $pin->starts_at !== null
            ? max(0, (int) round($today->diffInDays($pin->starts_at->copy()->timezone('Europe/Sofia')->startOfDay())))
            : 0;
        // An event that ends at 02:00 still belongs to the evening before.
        $last = $pin->expires_at?->copy()->timezone('Europe/Sofia')->subHours(5)->startOfDay();

        return [$from, $last === null ? $from : max($from, (int) round($today->diffInDays($last)))];
    }

    /**
     * Two weeks for the strip above the list, each with the number of its events.
     *
     * @param  list<array{pin: Pin, meters: float, path: string}>  $rows
     * @return list<array{day: int, short: string, number: string, title: string, count: int}>
     */
    public static function days(array $rows): array
    {
        $ranges = array_map(fn (array $row): array => self::dayRange($row['pin']), $rows);
        $days = [];

        foreach (range(0, 20) as $index) {
            $date = now('Europe/Sofia')->startOfDay()->addDays($index)->locale('bg');
            $days[] = [
                'day' => $index,
                'short' => $index === 0 ? 'Днес' : Str::ucfirst($date->translatedFormat('D')),
                'number' => $date->format('j'),
                'title' => Str::ucfirst($date->translatedFormat('l, j F')),
                'count' => count(array_filter($ranges, fn (array $range): bool => $range[0] <= $index && $range[1] >= $index)),
            ];
        }

        return $days;
    }

    /**
     * „Петък, 2 януари, 19:00“, and the last day when an event runs longer.
     */
    public static function dateLabel(Pin $pin): string
    {
        if ($pin->starts_at === null) {
            return self::whenLabel($pin);
        }

        $start = $pin->starts_at->copy()->timezone('Europe/Sofia')->locale('bg');
        $end = $pin->expires_at?->copy()->timezone('Europe/Sofia')->locale('bg');
        // Midnight means that the source gave no hour.
        $text = Str::ucfirst($start->translatedFormat('l, j F')).($start->format('H:i') === '00:00' ? '' : ', '.$start->format('H:i'));

        return $end !== null && $start->diffInHours($end) >= 36
            ? $text.' до '.$end->translatedFormat('j F')
            : $text;
    }

    public static function token(Pin $pin): string
    {
        $base = trim(Str::limit(self::slug($pin->message), 70, ''), '-');

        if ($base === '') {
            $base = 'pin';
        }

        return $base.'-'.$pin->id;
    }

    public static function path(Pin $pin, ?array $cities = null): ?string
    {
        $city = self::cityFor($pin, $cities ?? self::directory());

        if ($city === null) {
            return null;
        }

        return '/pins/'.$city['slug'].'/'.self::token($pin);
    }

    /**
     * @param  array{name: string, slug: string, latitude: float, longitude: float}  $city
     * Every event of the city, each date for itself. cards() of it has the size that MapCities::counts() gives.
     *
     * @return list<array{pin: Pin, meters: float, path: string}>
     */
    public static function pinsInCity(array $city, array $cities): array
    {
        $boxKm = MapCities::RADIUS_METERS / 1000;
        $latPad = $boxKm / 111.32;
        $lngPad = $boxKm / (111.32 * max(cos(deg2rad($city['latitude'])), 0.2));

        $query = Pin::query()
            ->onMap()
            ->whereNull('suppressed_at')
            ->whereBetween('latitude', [$city['latitude'] - $latPad, $city['latitude'] + $latPad])
            ->whereBetween('longitude', [$city['longitude'] - $lngPad, $city['longitude'] + $lngPad]);
        $rows = [];

        foreach ($query->get() as $pin) {
            $nearest = self::cityFor($pin, $cities);

            if ($nearest === null || $nearest['slug'] !== $city['slug']) {
                continue;
            }

            $path = '/pins/'.$city['slug'].'/'.self::token($pin);
            $rows[] = [
                'pin' => $pin,
                'meters' => $nearest['meters'],
                'path' => $path,
            ];
        }

        // What is on now comes first, then by date. A list of events is read by day, not by distance.
        $now = now();
        $time = fn (array $row): int => max($now->getTimestamp(), $row['pin']->starts_at?->getTimestamp() ?? 0);
        usort($rows, fn (array $a, array $b): int => [$time($a), $a['meters'], $a['pin']->id] <=> [$time($b), $b['meters'], $b['pin']->id]);

        return $rows;
    }

    /**
     * One row for an event on many dates. The first date leads, and all of them are in „dates“.
     *
     * @template T of array{pin: Pin, meters: float, path: string}
     *
     * @param  list<T>  $rows
     * @return list<T>
     */
    public static function cards(array $rows): array
    {
        $cards = [];

        foreach ($rows as $row) {
            $key = $row['pin']->series_key ?? '#'.$row['pin']->id;
            $cards[$key] ??= [...$row, 'dates' => []];
            $cards[$key]['dates'][] = $row;
        }

        return array_values($cards);
    }

    /**
     * The next events of the whole country that have a photo, for the page of all cities.
     *
     * @return list<array{pin: Pin, meters: float, path: string, city: string}>
     */
    public static function soonest(array $cities, int $limit): array
    {
        $rows = [];
        $seen = [];

        foreach (Pin::query()->onMap()->whereNotNull('image_path')->where('starts_at', '>', now())->orderBy('starts_at')->limit($limit * 6)->get() as $pin) {
            $city = self::cityFor($pin, $cities);
            $name = mb_strtolower($pin->message);

            // A tour visits many cities with one poster. It is shown once.
            if ($city === null || isset($seen[$name]) || $pin->isAnonymous()) {
                continue;
            }

            $seen[$name] = true;
            $rows[] = [
                'pin' => $pin,
                'meters' => $city['meters'],
                'path' => '/pins/'.$city['slug'].'/'.self::token($pin),
                'city' => $city['name'],
            ];

            if (count($rows) === $limit) {
                break;
            }
        }

        return $rows;
    }

    /**
     * Pages and cities. External links stay out of the XML file.
     *
     * @return list<array{title: string, links: list<array{label: string, path: string}>}>
     */
    public static function guide(): array
    {
        $pages = [
            ['label' => 'Начало', 'path' => '/'],
            ['label' => 'Картата', 'path' => '/map'],
            ['label' => 'Събития', 'path' => '/pins'],
            ['label' => 'Новото в Kostaa', 'path' => '/changelog'],
            ['label' => 'Как работи', 'path' => '/how'],
            ['label' => 'Контакт', 'path' => '/contact'],
            ['label' => 'Медиа', 'path' => '/media'],
            ['label' => 'Всички страници', 'path' => '/sitemap'],
            ['label' => 'API', 'path' => '/api'],
            ['label' => 'Карта за твоя сайт', 'path' => '/embeds'],
            ['label' => 'Discord', 'path' => 'https://discord.com/channels/1574875809603133562'],
        ];

        $cities = [];

        foreach (self::directory() as $city) {
            $cities[] = [
                'label' => $city['name'],
                'path' => '/pins/'.$city['slug'],
            ];
        }

        return [
            ['title' => 'Страници', 'links' => $pages],
            ['title' => 'Градове', 'links' => $cities],
        ];
    }

    /**
     * @return list<array{loc: string, lastmod: ?string}>
     */
    public static function sitemapUrls(string $root): array
    {
        $cities = self::directory();
        $urls = [
            ['loc' => $root.'/pins', 'lastmod' => null],
        ];

        foreach ($cities as $city) {
            $urls[] = ['loc' => $root.'/pins/'.$city['slug'], 'lastmod' => null];
        }

        Pin::query()
            ->onMap()
            ->whereNull('suppressed_at')
            ->orderBy('id')
            ->each(function (Pin $pin) use ($cities, $root, &$urls): void {
                $path = self::path($pin, $cities);

                if ($path === null || $pin->isAnonymous()) {
                    return;
                }

                $urls[] = [
                    'loc' => $root.$path,
                    'lastmod' => $pin->updated_at?->toAtomString(),
                ];
            });

        return $urls;
    }

    /**
     * @param  array{name: string, latitude: float, longitude: float}  $city
     * @return array<string, mixed>
     */
    public static function jsonLd(Pin $pin, array $city, string $url): array
    {
        $image = $pin->imageUrl() ?: LinkPreview::logo();
        $description = trim((string) $pin->description);
        $place = [
            '@type' => 'Place',
            'name' => $city['name'],
            'address' => [
                '@type' => 'PostalAddress',
                'addressLocality' => $city['name'],
                'addressCountry' => 'BG',
            ],
            'geo' => [
                '@type' => 'GeoCoordinates',
                'latitude' => round((float) $pin->latitude, 6),
                'longitude' => round((float) $pin->longitude, 6),
            ],
        ];

        $root = (string) parse_url($url, PHP_URL_SCHEME).'://'.(string) parse_url($url, PHP_URL_HOST);
        $event = $pin->starts_at !== null || in_array($pin->category, ['event', 'sport', 'art'], true);

        if ($event) {
            $node = [
                '@type' => 'Event',
                'name' => $pin->message,
                'description' => $description !== '' ? $description : LinkPreview::FALLBACK_DESCRIPTION,
                'image' => [$image],
                'url' => $url,
                'inLanguage' => 'bg',
                'eventStatus' => 'https://schema.org/EventScheduled',
                'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
                'startDate' => ($pin->starts_at ?? $pin->created_at)?->toAtomString(),
                'endDate' => $pin->expires_at?->toAtomString(),
                'location' => $place,
                'organizer' => [
                    '@type' => 'Organization',
                    'name' => 'Kostaa',
                    'url' => $root,
                ],
            ];
        } else {
            $node = $place;
            $node['name'] = $pin->message;
            $node['description'] = $description !== '' ? $description : LinkPreview::FALLBACK_DESCRIPTION;
            $node['image'] = $image;
            $node['url'] = $url;
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                $node,
                [
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Начало', 'item' => $root.'/'],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Събития', 'item' => $root.'/pins'],
                        ['@type' => 'ListItem', 'position' => 3, 'name' => $city['name'], 'item' => $root.'/pins/'.self::slug($city['name'])],
                        ['@type' => 'ListItem', 'position' => 4, 'name' => $pin->message, 'item' => $url],
                    ],
                ],
            ],
        ];
    }

    /**
     * The events of a city as a list for search engines. Notes from people stay out.
     *
     * @param  list<array{pin: Pin, meters: float, path: string}>  $rows
     * @param  array{name: string, slug: string}  $city
     * @return array<string, mixed>
     */
    public static function listJsonLd(array $rows, array $city, string $root): array
    {
        $public = array_values(array_filter($rows, fn (array $row): bool => ! $row['pin']->isAnonymous()));

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'ItemList',
                    'name' => 'Събития в '.$city['name'],
                    'numberOfItems' => count($public),
                    'itemListElement' => array_map(fn (array $row, int $index): array => [
                        '@type' => 'ListItem',
                        'position' => $index + 1,
                        'name' => $row['pin']->message,
                        'url' => $root.$row['path'],
                    ], array_slice($public, 0, 50), array_keys(array_slice($public, 0, 50))),
                ],
                [
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Начало', 'item' => $root.'/'],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Събития', 'item' => $root.'/pins'],
                        ['@type' => 'ListItem', 'position' => 3, 'name' => $city['name'], 'item' => $root.'/pins/'.$city['slug']],
                    ],
                ],
            ],
        ];
    }

    public static function whenLabel(Pin $pin): string
    {
        if ($pin->kind === Pin::KIND_UPCOMING && $pin->starts_at !== null && $pin->starts_at->isFuture()) {
            return self::relativeStart($pin->starts_at);
        }

        return self::timeLeft($pin->expires_at);
    }

    public static function startsSoon(Pin $pin): bool
    {
        if ($pin->starts_at === null) {
            return false;
        }

        if (! $pin->starts_at->isFuture()) {
            return $pin->expires_at === null || $pin->expires_at->isFuture();
        }

        return $pin->kind === Pin::KIND_UPCOMING
            && $pin->starts_at->lt(now()->addHours(24));
    }

    private static function relativeStart(\DateTimeInterface $start): string
    {
        $sofia = Carbon::parse($start)->timezone('Europe/Sofia');
        $today = now()->timezone('Europe/Sofia')->toDateString();
        $startDate = $sofia->toDateString();

        if ($startDate === $today) {
            $minutes = max(1, (int) round(now()->diffInMinutes($sofia, true)));

            if ($minutes < 60) {
                return 'след '.$minutes.' мин';
            }

            $hours = max(1, (int) round($minutes / 60));

            return 'след '.$hours.' '.($hours === 1 ? 'час' : 'часа');
        }

        $clock = $sofia->format('H:i');
        $days = (int) round(Carbon::parse($today, 'UTC')->diffInDays(Carbon::parse($startDate, 'UTC')));

        $at = $clock === '00:00' ? '' : ' в '.$clock;

        return $days <= 1 ? 'утре'.$at : 'след '.$days.' дни'.$at;
    }

    public static function distanceLabel(float $meters): string
    {
        if ($meters < 1000) {
            return max(1, (int) round($meters)).' м';
        }

        $kilometers = $meters / 1000;

        if ($kilometers < 10) {
            $rounded = number_format($kilometers, 1, '.', '');

            return rtrim(rtrim($rounded, '0'), '.').' км';
        }

        return ((int) round($kilometers)).' км';
    }

    public static function timeLeft(?Carbon $expires): string
    {
        if ($expires === null || $expires->isPast()) {
            return 'Изтече';
        }

        $minutes = max(1, (int) ceil($expires->diffInSeconds(now(), true) / 60));
        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);
        $rest = $minutes % 60;

        if ($days === 0) {
            if ($hours === 0) {
                return 'още '.$rest.' мин';
            }

            return $rest === 0 ? 'още '.$hours.' ч' : 'още '.$hours.' ч '.$rest.' мин';
        }

        $dayLabel = $days === 1 ? '1 ден' : $days.' дни';

        if ($hours === 0 && $rest === 0) {
            return 'още '.$dayLabel;
        }

        if ($hours === 0) {
            return 'още '.$dayLabel.' и '.$rest.' мин';
        }

        $hourLabel = $hours === 1 ? '1 час' : $hours.' часа';

        return 'още '.$dayLabel.' и '.$hourLabel;
    }

    private static function slug(string $value): string
    {
        $slug = Str::slug(Str::ascii($value));

        return $slug !== '' ? $slug : 'pin';
    }
}
