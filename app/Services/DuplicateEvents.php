<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Pin;
use App\Support\PinPage;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The same event read from two places. One pin stays. The others are hidden, so the next import leaves them alone.
 *
 * Sources write one event in different ways: other quotes and dashes, the city or the year in the name, the hour of
 * the doors or the hour of the show, or no hour at all. So names are compared by their words, and hours may differ
 * a little. Two hours of one show from one source are two shows, and never fold into each other.
 */
class DuplicateEvents
{
    /** The same name in the same city. One source gives the doors and the other the show. */
    private const NAME_MINUTES = 120;

    /** One name inside the other. These have to share the place and nearly the hour. */
    private const PART_MINUTES = 30;

    private const PART_METERS = 400;

    private const NEAR_METERS = 1500;

    /** An event this long is a festival or an exhibition, and is listed once however many pages it has. */
    private const LONG_MINUTES = 12 * 60;

    /** Words that say nothing about which event it is. */
    private const FILLER = [
        'в', 'във', 'на', 'с', 'със', 'и', 'от', 'за', 'по', 'до', 'при', 'г', 'год', 'година', 'the', 'a', 'and', 'in', 'at', 'of',
        'live', 'на живо', 'живо', 'концерт', 'concert', 'sold', 'out', 'official', 'представя', 'presents', 'pres',
    ];

    /**
     * @return list<array{keeper: Pin, hidden: list<int>}>
     */
    public static function collapse(): array
    {
        $pins = Pin::query()
            ->whereNotNull('source')
            ->where('source', '!=', '')
            ->whereNotNull('starts_at')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereNull('suppressed_at')
            ->where('expires_at', '>', now())
            ->where('kind', '!=', Pin::KIND_UNASSIGNED)
            ->orderBy('id')
            ->get();

        $devices = Device::query()
            ->whereIn('device_hash', $pins->pluck('device_hash')->unique()->filter()->all())
            ->get()
            ->keyBy('device_hash');

        $folded = [];

        foreach (self::groups($pins) as $group) {
            $keeper = self::keeper($group, $devices);
            $hidden = [];

            foreach ($group as $pin) {
                if ($pin->id === $keeper->id) {
                    continue;
                }

                $pin->forceFill([
                    'expires_at' => now(),
                    'suppressed_at' => now(),
                ])->save();
                $hidden[] = $pin->id;
            }

            $folded[] = ['keeper' => $keeper, 'hidden' => $hidden];
        }

        return $folded;
    }

    /**
     * @param  Collection<int, Pin>  $pins
     * @return list<Collection<int, Pin>>
     */
    public static function groups(Collection $pins): array
    {
        $cities = PinPage::directory();
        $byCity = [];

        foreach ($pins as $pin) {
            $city = PinPage::cityFor($pin, $cities);
            $words = $city === null ? [] : self::words((string) $pin->message, $city);

            if ($words !== []) {
                $byCity[$city['name']][] = ['pin' => $pin, 'words' => $words];
            }
        }

        $groups = [];

        foreach ($byCity as $rows) {
            array_push($groups, ...self::groupCity($rows));
        }

        return $groups;
    }

    /**
     * The words of a name that tell events apart, in Latin letters, without the city and the year.
     *
     * @param  array{name: string, slug: string, find: string}  $city
     * @return list<string>
     */
    public static function words(string $name, array $city): array
    {
        $plain = static fn (string $text): string => trim(
            (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(\Normalizer::normalize($text, \Normalizer::FORM_KC) ?: $text)),
        );
        $all = array_filter(explode(' ', $plain($name)), fn (string $word): bool => $word !== '');
        $latin = static fn (string $word): string => Str::slug(Str::ascii($word)) ?: $word;
        $drop = array_map($latin, [...self::FILLER, ...explode(' ', $plain($city['name'].' '.$city['find']))]);
        $words = array_values(array_unique(array_filter(
            array_map($latin, $all),
            fn (string $word): bool => ! in_array($word, $drop, true) && preg_match('/^20\d\d$/', $word) !== 1,
        )));

        // A name made only of such words, like „Концерт в София“, is compared as it is written.
        if ($words === []) {
            $words = array_values(array_unique(array_map($latin, $all)));
        }

        sort($words);

        return $words;
    }

    /**
     * @param  list<array{pin: Pin, words: list<string>}>  $rows
     * @return list<Collection<int, Pin>>
     */
    private static function groupCity(array $rows): array
    {
        $pairs = [];
        $count = count($rows);

        for ($left = 0; $left < $count; $left++) {
            for ($right = $left + 1; $right < $count; $right++) {
                $gap = self::gap($rows[$left], $rows[$right]);

                if ($gap !== null) {
                    $pairs[] = [$gap, $left, $right];
                }
            }
        }

        // The closest hours go first, so a show at 10:00 finds its own copy before the one at 11:30.
        sort($pairs);
        $groupOf = range(0, max(0, $count - 1));
        $members = array_map(fn (int $index): array => [$index], $groupOf);

        foreach ($pairs as [, $left, $right]) {
            $into = $groupOf[$left];
            $from = $groupOf[$right];

            if ($into === $from || ! self::canJoin($members[$into], $members[$from], $rows)) {
                continue;
            }

            foreach ($members[$from] as $index) {
                $groupOf[$index] = $into;
                $members[$into][] = $index;
            }
            $members[$from] = [];
        }

        $groups = [];

        foreach ($members as $group) {
            if (count($group) > 1) {
                $groups[] = collect($group)->map(fn (int $index): Pin => $rows[$index]['pin'])->values();
            }
        }

        return $groups;
    }

    /**
     * How far apart two copies start, in minutes. Null when they are different events.
     *
     * @param  array{pin: Pin, words: list<string>}  $left
     * @param  array{pin: Pin, words: list<string>}  $right
     */
    private static function gap(array $left, array $right): ?int
    {
        [$a, $b] = [$left['pin'], $right['pin']];
        $gap = intdiv(abs($a->starts_at->getTimestamp() - $b->starts_at->getTimestamp()), 60);
        $sameName = $left['words'] === $right['words'];

        $meters = Pin::metersBetween($a->latitude, $a->longitude, $b->latitude, $b->longitude);

        // „Новогодишен концерт“ can be two concerts across the city. One common word is enough only at one place or hour.
        if ($sameName && count($left['words']) < 2 && $gap > 0 && $meters > self::NEAR_METERS) {
            return null;
        }

        // One source has the festival from its first day to its last, and the other only a part of it.
        if ($a->source !== $b->source && (self::isLong($a) || self::isLong($b)) && $meters <= self::NEAR_METERS) {
            [$long, $part] = self::minutes($a) >= self::minutes($b) ? [$a, $b] : [$b, $a];
            $inside = $part->starts_at->greaterThanOrEqualTo($long->starts_at->copy()->subHours(12))
                && $part->starts_at->lessThan($long->expires_at);

            if ($inside && ($sameName && count($left['words']) > 1 || self::isLong($part) && self::sameNight($a, $b) && self::contains($left['words'], $right['words']))) {
                return self::NAME_MINUTES + 2;
            }
        }

        // An organiser posts one workshop three times, with a word more or less in the name.
        if (! $sameName && $a->source === 'facebook' && $b->source === 'facebook' && $gap === 0 && $meters <= 100
            && count(array_intersect($left['words'], $right['words'])) >= max(3, 0.5 * count(array_unique([...$left['words'], ...$right['words']])))) {
            return 0;
        }

        if (! $sameName) {
            [$small, $big] = count($left['words']) <= count($right['words'])
                ? [$left['words'], $right['words']]
                : [$right['words'], $left['words']];
            $part = $a->source !== $b->source
                && array_diff($small, $big) === []
                && mb_strlen(implode('', $small)) >= 5
                && $meters <= self::PART_METERS;

            if (! $part) {
                return null;
            }
        }

        if ($gap <= ($sameName ? self::NAME_MINUTES : self::PART_MINUTES)) {
            return $gap;
        }

        // Midnight means that a source did not know the hour. The day is then enough.
        if ($a->source !== $b->source && self::withoutHour($a) !== self::withoutHour($b) && self::sameNight($a, $b)) {
            return self::NAME_MINUTES + 1;
        }

        return null;
    }

    /**
     * @param  list<int>  $left
     * @param  list<int>  $right
     * @param  list<array{pin: Pin, words: list<string>}>  $rows
     */
    private static function canJoin(array $left, array $right, array $rows): bool
    {
        foreach ($left as $one) {
            foreach ($right as $two) {
                [$a, $b] = [$rows[$one]['pin'], $rows[$two]['pin']];
                $apart = abs($a->starts_at->getTimestamp() - $b->starts_at->getTimestamp()) >= 60;

                if ($a->source === $b->source && $apart && ! (self::isLong($a) && self::isLong($b))) {
                    return false;
                }
            }
        }

        return true;
    }

    private static function isLong(Pin $pin): bool
    {
        return self::minutes($pin) >= self::LONG_MINUTES;
    }

    private static function minutes(Pin $pin): int
    {
        return $pin->expires_at === null ? 0 : (int) $pin->starts_at->diffInMinutes($pin->expires_at, true);
    }

    /**
     * All words of one name are in the other.
     *
     * @param  list<string>  $left
     * @param  list<string>  $right
     */
    private static function contains(array $left, array $right): bool
    {
        [$small, $big] = count($left) <= count($right) ? [$left, $right] : [$right, $left];

        return array_diff($small, $big) === [] && mb_strlen(implode('', $small)) >= 5;
    }

    private static function withoutHour(Pin $pin): bool
    {
        return $pin->starts_at->copy()->timezone('Europe/Sofia')->format('H:i') === '00:00';
    }

    /** A club night saved as midnight of its day, and the same night with its real hour. */
    private static function sameNight(Pin $a, Pin $b): bool
    {
        $day = static fn (Pin $pin): string => $pin->starts_at->copy()->timezone('Europe/Sofia')->toDateString();

        return $day($a) === $day($b);
    }

    /**
     * @param  Collection<int, Pin>  $pins
     * @param  Collection<string, Device>  $devices
     */
    public static function keeper(Collection $pins, Collection $devices): Pin
    {
        /** @var Pin $keeper */
        $keeper = $pins->sort(function (Pin $left, Pin $right) use ($devices): int {
            if (self::visible($left, $devices) !== self::visible($right, $devices)) {
                return self::visible($left, $devices) ? -1 : 1;
            }

            if ((bool) $left->placed_manually !== (bool) $right->placed_manually) {
                return $left->placed_manually ? -1 : 1;
            }

            // The copy that knows its hour is worth more than the one with a photo.
            if (self::withoutHour($left) !== self::withoutHour($right)) {
                return self::withoutHour($left) ? 1 : -1;
            }

            $leftImage = is_string($left->image_path) && $left->image_path !== '';
            $rightImage = is_string($right->image_path) && $right->image_path !== '';

            if ($leftImage !== $rightImage) {
                return $leftImage ? -1 : 1;
            }

            $length = mb_strlen((string) $right->description) <=> mb_strlen((string) $left->description);

            if ($length !== 0) {
                return $length;
            }

            return $left->id <=> $right->id;
        })->first();

        return $keeper;
    }

    /**
     * @param  Collection<string, Device>  $devices
     */
    private static function visible(Pin $pin, Collection $devices): bool
    {
        $device = $devices->get($pin->device_hash);

        return $device === null || $device->showsPins();
    }
}
