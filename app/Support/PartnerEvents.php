<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Pin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class PartnerEvents
{
    /**
     * @var array<string, array{name: string, detail: string}>
     */
    public const TIMES = [
        'now' => [
            'name' => 'Сега',
            'detail' => 'Събитието е започнало и още не е свършило.',
        ],
        'today' => [
            'name' => 'Днес',
            'detail' => 'Прозорецът му застъпва днешния ден по Европа/София.',
        ],
        'tomorrow' => [
            'name' => 'Утре',
            'detail' => 'Прозорецът му застъпва утрешния ден по Европа/София.',
        ],
        'weekend' => [
            'name' => 'Уикенд',
            'detail' => 'Застъпва тази събота или неделя. В неделя е само неделята.',
        ],
        '4d' => [
            'name' => 'Тия дни',
            'detail' => 'Започва до 4 дни. Вече започналите също влизат.',
        ],
        '10d' => [
            'name' => '10 дни',
            'detail' => 'Започва до 10 дни. Вече започналите също влизат.',
        ],
        'all' => [
            'name' => 'Всичко',
            'detail' => 'Всяко събитие, което още не е изтекло. Това е стойността, ако time липсва.',
        ],
    ];

    /**
     * @return list<array{slug: string, name: string, latitude: float, longitude: float}>
     */
    public static function cities(): array
    {
        return array_map(fn (array $city): array => [
            'slug' => $city['slug'],
            'name' => $city['name'],
            'latitude' => $city['latitude'],
            'longitude' => $city['longitude'],
        ], PinPage::directory());
    }

    /**
     * @return list<array{slug: string, name: string}>
     */
    public static function types(): array
    {
        $types = [];

        foreach (Category::options() as $slug => $name) {
            $types[] = ['slug' => $slug, 'name' => $name];
        }

        return $types;
    }

    /**
     * @return list<array{id: string, name: string, detail: string}>
     */
    public static function times(): array
    {
        $times = [];

        foreach (self::TIMES as $id => $time) {
            $times[] = [
                'id' => $id,
                'name' => $time['name'],
                'detail' => $time['detail'],
            ];
        }

        return $times;
    }

    /**
     * @param  array{city: ?string, type: ?string, time: string, from?: ?string, to?: ?string, q?: ?string, latitude?: ?float, longitude?: ?float, radius?: ?float, page: int, limit: int}  $filters
     * @return array{data: list<array<string, mixed>>, page: int, pages: int, limit: int, total: int, next: ?int}
     */
    public static function events(array $filters): array
    {
        $cities = PinPage::directory();
        $city = $filters['city'] === null
            ? null
            : PinPage::cityBySlug($cities, $filters['city']);
        $query = self::published();

        if ($filters['type'] !== null) {
            $query->where('category', $filters['type']);
        }

        $until = match ($filters['time']) {
            '4d' => now()->addDays(4),
            '10d' => now()->addDays(10),
            default => null,
        };

        if ($filters['time'] === 'now') {
            $query->where('starts_at', '<=', now());
        } elseif (in_array($filters['time'], ['today', 'tomorrow', 'weekend'], true)) {
            self::between($query, ...self::window($filters['time']));
        } elseif ($until !== null) {
            $query->where('starts_at', '<=', $until);
        }

        // Dates without an hour are whole days in Sofia.
        if (($filters['from'] ?? null) !== null || ($filters['to'] ?? null) !== null) {
            self::between(
                $query,
                self::day($filters['from'] ?? null)?->startOfDay() ?? now(),
                self::day($filters['to'] ?? null)?->endOfDay() ?? now()->addYears(5),
            );
        }

        $words = preg_split('/\s+/u', $filters['q'] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $word) {
            // SQLite does not know capital letters in Cyrillic, so both ways of writing are asked for.
            $query->where(function ($any) use ($word): void {
                foreach (array_unique([$word, mb_strtolower($word), Str::ucfirst(mb_strtolower($word)), mb_strtoupper($word)]) as $form) {
                    $like = '%'.addcslashes($form, '\\%_').'%';
                    // The escape sign is bound, because MySQL and SQLite read a backslash in quotes differently.
                    $any->orWhereRaw('message like ? escape ?', [$like, '\\'])->orWhereRaw('description like ? escape ?', [$like, '\\']);
                }
            });
        }

        $near = isset($filters['latitude'], $filters['longitude'])
            ? ['latitude' => $filters['latitude'], 'longitude' => $filters['longitude'], 'meters' => ($filters['radius'] ?? 10) * 1000]
            : null;

        if ($city !== null) {
            self::inBox($query, $city['latitude'], $city['longitude'], MapCities::RADIUS_METERS);
        }

        if ($near !== null) {
            self::inBox($query, $near['latitude'], $near['longitude'], $near['meters']);
        }

        $page = $filters['page'];
        $limit = $filters['limit'];
        $query->orderBy('starts_at')->orderBy('id');

        if ($city === null && $near === null) {
            $total = (clone $query)->count();
            $shown = $query->forPage($page, $limit)->get();
        } else {
            $rows = $query->get()->filter(function (Pin $pin) use ($cities, $city, $near): bool {
                if ($near !== null && Pin::metersBetween((float) $pin->latitude, (float) $pin->longitude, $near['latitude'], $near['longitude']) > $near['meters']) {
                    return false;
                }

                if ($city === null) {
                    return true;
                }

                $found = PinPage::cityFor($pin, $cities);

                return $found !== null && $found['slug'] === $city['slug'];
            })->values();
            $total = $rows->count();
            $shown = $rows->slice(($page - 1) * $limit, $limit);
        }

        return [
            'data' => $shown
                ->map(fn (Pin $pin): array => self::payload($pin, $cities))
                ->values()
                ->all(),
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $limit)),
            'limit' => $limit,
            'total' => $total,
            'next' => $page * $limit < $total ? $page + 1 : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $id): ?array
    {
        $pin = self::published()->find($id);

        return $pin === null ? null : self::payload($pin, PinPage::directory());
    }

    /**
     * Imported events and events placed by the team. A note from a person is never given to partners.
     *
     * @return Builder<Pin>
     */
    private static function published(): Builder
    {
        return Pin::query()->onMap()->whereNotNull('starts_at')->notAnonymous();
    }

    /** A rough square around a place, so the database leaves out the far pins before the exact distance is measured. */
    private static function inBox(Builder $query, float $latitude, float $longitude, float $meters): void
    {
        // A little wider than the circle, so rounding never drops a pin on its edge.
        $km = $meters / 1000 * 1.01;
        $latPad = $km / 111.0;
        $lngPad = $km / (111.0 * max(cos(deg2rad($latitude)), 0.01));
        $query->whereBetween('latitude', [$latitude - $latPad, $latitude + $latPad])
            ->whereBetween('longitude', [$longitude - $lngPad, $longitude + $lngPad]);
    }

    /** What is on at any moment between two instants. */
    private static function between(Builder $query, Carbon $from, Carbon $to): void
    {
        $query->where('starts_at', '<=', $to->copy()->utc())->where('expires_at', '>', $from->copy()->utc());
    }

    private static function day(?string $value): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value, 'Europe/Sofia');
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private static function window(string $time): array
    {
        $today = Carbon::now('Europe/Sofia')->startOfDay();
        $first = match ($time) {
            'tomorrow' => $today->copy()->addDay(),
            'weekend' => $today->isWeekend() ? $today->copy() : $today->copy()->next(Carbon::SATURDAY),
            default => $today->copy(),
        };
        $last = $time === 'weekend' && ! $first->isSunday() ? $first->copy()->addDay() : $first->copy();

        return [$first, $last->endOfDay()];
    }

    /**
     * @param  list<array{name: string, slug: string, latitude: float, longitude: float, find?: string}>  $cities
     * @return array<string, mixed>
     */
    private static function payload(Pin $pin, array $cities): array
    {
        $city = PinPage::cityFor($pin, $cities);
        $path = $city === null ? null : '/pins/'.$city['slug'].'/'.PinPage::token($pin);

        return [
            'id' => $pin->id,
            'title' => $pin->title(),
            'description' => $pin->description,
            'type' => $pin->category,
            'city' => $city['slug'] ?? null,
            'city_name' => $city['name'] ?? null,
            'latitude' => $pin->latitude,
            'longitude' => $pin->longitude,
            'starts_at' => $pin->starts_at?->toIso8601String(),
            'ends_at' => $pin->expires_at->toIso8601String(),
            'image_url' => $pin->imageUrl(),
            'thumb_url' => $pin->thumbUrl(),
            'url' => $path === null ? null : url($path),
            'updated_at' => $pin->updated_at?->toIso8601String(),
        ];
    }
}
