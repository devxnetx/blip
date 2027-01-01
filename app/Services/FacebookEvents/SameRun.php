<?php

namespace App\Services\FacebookEvents;

use App\Models\Pin;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Facebook publishes one long event again for each day, with a new id.
 * Those copies share a title, a place, and a description.
 */
class SameRun
{
    /** An exhibition is open for hours each day, and some of its days may be missing from the list. */
    public const GAP_MINUTES = 14 * 24 * 60;

    public const OPEN_MINUTES = 6 * 60;

    /** A class or a concert is one event only on days that follow each other. Every Sunday is not. */
    public const SHORT_GAP_MINUTES = 30 * 60;

    public const METERS = 300;

    public static function matches(Pin $pin, ParsedEvent $event): bool
    {
        if ($pin->external_id === $event->id) {
            return false;
        }

        return self::same(
            $pin->message,
            $pin->description,
            $pin->latitude,
            $pin->longitude,
            $pin->starts_at,
            $pin->expires_at,
            $event->title,
            $event->description,
            $event->latitude,
            $event->longitude,
            $event->startsAt,
            $event->endsAt,
        );
    }

    public static function pair(Pin $left, Pin $right): bool
    {
        if ($left->id === $right->id) {
            return false;
        }

        return self::same(
            $left->message,
            $left->description,
            $left->latitude,
            $left->longitude,
            $left->starts_at,
            $left->expires_at,
            $right->message,
            $right->description,
            $right->latitude,
            $right->longitude,
            $right->starts_at,
            $right->expires_at,
        );
    }

    /**
     * @param  Collection<int, Pin>  $pins
     * @return list<Collection<int, Pin>>
     */
    public static function groups(Collection $pins): array
    {
        $pins = $pins->values();
        $count = $pins->count();
        $parent = range(0, $count - 1);

        for ($left = 0; $left < $count; $left++) {
            for ($right = $left + 1; $right < $count; $right++) {
                if (! self::pair($pins[$left], $pins[$right])) {
                    continue;
                }

                self::unite($parent, $left, $right);
            }
        }

        $groups = [];

        for ($index = 0; $index < $count; $index++) {
            $groups[self::find($parent, $index)][] = $pins[$index];
        }

        $clusters = [];

        foreach ($groups as $group) {
            if (count($group) > 1) {
                $clusters[] = collect($group);
            }
        }

        return $clusters;
    }

    public static function keeper(Collection $pins): Pin
    {
        $open = $pins->filter(fn (Pin $pin): bool => $pin->suppressed_at === null);
        $choice = $open->isNotEmpty() ? $open : $pins;

        /** @var Pin $keeper */
        $keeper = $choice->sort(function (Pin $left, Pin $right): int {
            if ((bool) $left->placed_manually !== (bool) $right->placed_manually) {
                return $left->placed_manually ? -1 : 1;
            }

            $span = self::spanMinutes($right->starts_at, $right->expires_at) <=> self::spanMinutes($left->starts_at, $left->expires_at);

            if ($span !== 0) {
                return $span;
            }

            return $left->id <=> $right->id;
        })->first();

        return $keeper;
    }

    /**
     * Stretch a pin across every day of the run. A later import of one day
     * must not pull the end back to that day.
     */
    public static function cover(Pin $pin, Carbon $start, Carbon $end): void
    {
        if ($pin->starts_at !== null && $pin->starts_at->lt($start)) {
            $start = $pin->starts_at->copy();
        }

        if ($pin->expires_at !== null && $pin->expires_at->gt($end)) {
            $end = $pin->expires_at->copy();
        }

        if ($end->lessThanOrEqualTo($start)) {
            return;
        }

        $minutes = max(1, min(65535, self::spanMinutes($start, $end)));
        $attributes = [
            'starts_at' => $start,
            'expires_at' => $end,
            'duration_minutes' => $minutes,
            'run_starts_at' => $start,
            'run_ends_at' => $end,
        ];

        if (! $pin->placed_manually) {
            if ($pin->latitude === null || $pin->longitude === null) {
                $attributes['kind'] = Pin::KIND_UNASSIGNED;
            } elseif ($start->isFuture()) {
                $attributes['kind'] = Pin::KIND_UPCOMING;
            } else {
                $attributes['kind'] = Pin::KIND_NORMAL;
            }
        }

        $pin->forceFill($attributes)->save();
    }

    private static function same(
        ?string $leftTitle,
        ?string $leftDescription,
        ?float $leftLatitude,
        ?float $leftLongitude,
        ?Carbon $leftStart,
        ?Carbon $leftEnd,
        ?string $rightTitle,
        ?string $rightDescription,
        ?float $rightLatitude,
        ?float $rightLongitude,
        ?Carbon $rightStart,
        ?Carbon $rightEnd,
    ): bool {
        $title = self::text($leftTitle);
        $description = self::text($leftDescription);

        if ($title === '' || $description === '') {
            return false;
        }

        if ($title !== self::text($rightTitle) || $description !== self::text($rightDescription)) {
            return false;
        }

        if (! self::close($leftLatitude, $leftLongitude, $rightLatitude, $rightLongitude)) {
            return false;
        }

        $open = min(self::spanMinutes($leftStart, $leftEnd), self::spanMinutes($rightStart, $rightEnd)) >= self::OPEN_MINUTES;

        return self::gapMinutes($leftStart, $leftEnd, $rightStart, $rightEnd) <= ($open ? self::GAP_MINUTES : self::SHORT_GAP_MINUTES);
    }

    private static function text(?string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $value)));
    }

    private static function close(?float $leftLatitude, ?float $leftLongitude, ?float $rightLatitude, ?float $rightLongitude): bool
    {
        $left = $leftLatitude !== null && $leftLongitude !== null;
        $right = $rightLatitude !== null && $rightLongitude !== null;

        if (! $left && ! $right) {
            return true;
        }

        if (! $left || ! $right) {
            return false;
        }

        return Pin::metersBetween($leftLatitude, $leftLongitude, $rightLatitude, $rightLongitude) <= self::METERS;
    }

    private static function gapMinutes(?Carbon $leftStart, ?Carbon $leftEnd, ?Carbon $rightStart, ?Carbon $rightEnd): int
    {
        if ($leftStart === null || $leftEnd === null || $rightStart === null || $rightEnd === null) {
            return PHP_INT_MAX;
        }

        $leftFrom = $leftStart->getTimestamp();
        $leftTo = $leftEnd->getTimestamp();
        $rightFrom = $rightStart->getTimestamp();
        $rightTo = $rightEnd->getTimestamp();

        if ($leftFrom <= $rightTo && $rightFrom <= $leftTo) {
            return 0;
        }

        $gap = $leftTo < $rightFrom ? $rightFrom - $leftTo : $leftFrom - $rightTo;

        return (int) round($gap / 60);
    }

    private static function spanMinutes(?Carbon $start, ?Carbon $end): int
    {
        if ($start === null || $end === null || $end->lessThanOrEqualTo($start)) {
            return 0;
        }

        return max(0, (int) round(($end->getTimestamp() - $start->getTimestamp()) / 60));
    }

    /**
     * @param  list<int>  $parent
     */
    private static function unite(array &$parent, int $left, int $right): void
    {
        $left = self::find($parent, $left);
        $right = self::find($parent, $right);

        if ($left !== $right) {
            $parent[$right] = $left;
        }
    }

    /**
     * @param  list<int>  $parent
     */
    private static function find(array &$parent, int $index): int
    {
        while ($parent[$index] !== $index) {
            $parent[$index] = $parent[$parent[$index]];
            $index = $parent[$index];
        }

        return $index;
    }
}
