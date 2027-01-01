<?php

namespace App\Services;

use App\Models\Pin;
use App\Support\Abroad;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One event that a source sells or lists day by day: a championship from the 24th to the 27th with four pages, a
 * festival with „Ден 1“ and „Ден 2“. One pin stays, from the first day to the last, and the other days are hidden.
 *
 * Only days that follow each other are one event. The same play next month is another show, and so are two shows on
 * one day. The span is kept beside the pin, because the next import reads the first page again and knows one day only.
 */
class EventRuns
{
    private const METERS = 300;

    private const DAY_MARK = '/(?:[\s,–—|:(-]*)\b(?:day|ден)\s*\d{1,2}\b\)?(?:\s*[·•|–—-]\s*(?:понеделник|вторник|сряда|четвъртък|петък|събота|неделя))?/ui';

    private const DATE_MARK = '/[\s,–—|(-]*(?<!\d)\d{1,2}[.\/]\d{1,2}(?:[.\/]\d{2,4})?(?!\d)\)?\s*(?:г\.?)?/u';

    /**
     * @return list<array{keeper: Pin, hidden: list<int>}>
     */
    public static function collapse(bool $dry = false): array
    {
        $pins = Pin::query()
            ->whereNotNull('source')
            ->where('source', '!=', '')
            ->whereNotNull('external_id')
            ->whereNotNull('starts_at')
            ->whereNull('suppressed_at')
            ->where('expires_at', '>', now())
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        // Pins that were saved before the sellers' foreign events were left out.
        foreach ($dry ? [] : $pins->whereIn('source', ['kupibileti', 'bilet']) as $pin) {
            if (! $pin->placed_manually && Abroad::named((string) $pin->message)) {
                $pin->forceFill(['expires_at' => now(), 'suppressed_at' => now()])->save();
            }
        }

        $pins = $pins->whereNull('suppressed_at')->values();
        $folded = self::foldRenamed($pins, $dry);
        $gone = array_merge([], ...array_column($folded, 'hidden'));
        $pins = $pins->reject(fn (Pin $pin): bool => in_array($pin->id, $gone, true))->values();

        foreach (self::groups($pins) as $group) {
            $keeper = $group->firstWhere('placed_manually', true) ?? $group->first();
            $others = $group->filter(fn (Pin $pin): bool => $pin->id !== $keeper->id);

            if (! $dry) {
                self::keep($keeper, $group);

                foreach ($others as $pin) {
                    $pin->forceFill(['expires_at' => now(), 'suppressed_at' => now()])->save();
                }
            }

            $folded[] = ['keeper' => $keeper, 'hidden' => $others->pluck('id')->values()->all()];
        }

        return $folded;
    }

    /**
     * The sellers end an address with the number of the event. The words before it change when somebody fixes the name.
     */
    public static function renamed(string $source, string $slug): ?Pin
    {
        $number = self::number($slug);

        return $number === null ? null : Pin::query()
            ->where('source', $source)
            ->where('external_id', 'like', '%-'.$number)
            ->orderByRaw('suppressed_at is not null')
            ->orderByDesc('id')
            ->first();
    }

    private static function number(string $slug): ?string
    {
        return preg_match('/-(\d{3,})$/', $slug, $match) === 1 ? $match[1] : null;
    }

    /**
     * Two pins from one address that was renamed. The newer one has the present name.
     *
     * @param  Collection<int, Pin>  $pins
     * @return list<array{keeper: Pin, hidden: list<int>}>
     */
    private static function foldRenamed(Collection $pins, bool $dry): array
    {
        $folded = [];
        $groups = $pins->filter(fn (Pin $pin): bool => in_array($pin->source, ['kupibileti', 'bilet'], true) && self::number((string) $pin->external_id) !== null)
            ->groupBy(fn (Pin $pin): string => $pin->source.self::number((string) $pin->external_id).$pin->starts_at->getTimestamp());

        foreach ($groups->filter(fn (Collection $group): bool => $group->count() > 1) as $group) {
            $keeper = $group->sortByDesc('id')->first();
            $others = $group->filter(fn (Pin $pin): bool => $pin->id !== $keeper->id);

            if (! $dry) {
                $others->each(fn (Pin $pin) => $pin->forceFill(['expires_at' => now(), 'suppressed_at' => now()])->save());
            }

            $folded[] = ['keeper' => $keeper, 'hidden' => $others->pluck('id')->values()->all()];
        }

        return $folded;
    }

    /**
     * Give a page that knows only its own day the whole span that was found before.
     *
     * @param  object{startsAt: Carbon, endsAt: Carbon, title: string}  $event
     */
    public static function widen(object $event, ?Pin $pin): void
    {
        if ($pin?->run_ends_at === null || $pin->run_starts_at === null || $pin->run_ends_at->isPast()) {
            return;
        }

        if ($pin->run_starts_at->lessThan($event->startsAt)) {
            $event->startsAt = $pin->run_starts_at->copy();
        }

        if ($pin->run_ends_at->greaterThan($event->endsAt)) {
            $event->endsAt = $pin->run_ends_at->copy();
        }

        $event->title = self::bareTitle($event->title);
    }

    /**
     * @param  Collection<int, Pin>  $pins
     * @return list<Collection<int, Pin>>
     */
    public static function groups(Collection $pins): array
    {
        $byName = [];

        foreach ($pins as $pin) {
            $title = (string) $pin->message;
            $bare = self::bareTitle($title);
            $words = DuplicateEvents::words($bare, ['name' => '', 'slug' => '', 'find' => '']);
            $placed = $pin->latitude !== null && $pin->longitude !== null;

            // Without a place, the same name on two evenings can be a tour. „Ден 1“ and „Ден 2“ cannot.
            if ($words !== [] && ($placed || preg_match(self::DAY_MARK, $title) === 1)) {
                $byName[$pin->source.'|'.($placed ? '1' : '0').'|'.implode(' ', $words)][] = $pin;
            }
        }

        $groups = [];

        foreach ($byName as $rows) {
            while (count($rows) > 1) {
                $run = [array_shift($rows)];
                $rest = [];

                foreach ($rows as $pin) {
                    if (self::near($run[0], $pin) && self::follows($run, $pin)) {
                        $run[] = $pin;
                    } else {
                        $rest[] = $pin;
                    }
                }

                $rows = $rest;
                $days = array_unique(array_map(fn (Pin $pin): string => self::day($pin->starts_at)->toDateString(), $run));

                if (count($days) > 1) {
                    $groups[] = collect($run);
                }
            }
        }

        return $groups;
    }

    /** The name without the mark of its day, when something is left of it. */
    public static function bareTitle(string $title): string
    {
        $bare = trim((string) preg_replace([self::DAY_MARK, self::DATE_MARK], [' ', ' '], $title));
        $bare = trim((string) preg_replace('/\s+/u', ' ', $bare));

        return mb_strlen($bare) >= 5 ? $bare : $title;
    }

    /**
     * @param  Collection<int, Pin>  $group
     */
    private static function keep(Pin $keeper, Collection $group): void
    {
        $start = $group->map(fn (Pin $pin): Carbon => $pin->starts_at)->sort()->first()->copy();
        $end = $group->map(fn (Pin $pin): Carbon => $pin->expires_at)->sort()->last()->copy();
        $photo = $group->first(fn (Pin $pin): bool => (string) $pin->image_path !== '');
        $text = $group->sortByDesc(fn (Pin $pin): int => mb_strlen((string) $pin->description))->first();

        $keeper->forceFill([
            'message' => self::bareTitle((string) $keeper->message),
            'starts_at' => $start,
            'expires_at' => $end,
            'run_starts_at' => $start,
            'run_ends_at' => $end,
            'duration_minutes' => max(1, min(65535, (int) round(($end->getTimestamp() - $start->getTimestamp()) / 60))),
            'description' => $keeper->description ?: $text?->description,
            'image_path' => $keeper->image_path ?: $photo?->image_path,
        ])->save();
    }

    /**
     * @param  non-empty-list<Pin>  $run
     */
    private static function follows(array $run, Pin $pin): bool
    {
        $last = max(array_map(fn (Pin $one): int => $one->expires_at->getTimestamp(), $run));
        $until = self::day(Carbon::createFromTimestampUTC($last)->subHours(5));
        $from = self::day($pin->starts_at);

        return $from->lessThanOrEqualTo($until->addDay());
    }

    private static function near(Pin $left, Pin $right): bool
    {
        if ($left->latitude === null || $right->latitude === null) {
            return true;
        }

        return Pin::metersBetween((float) $left->latitude, (float) $left->longitude, (float) $right->latitude, (float) $right->longitude) <= self::METERS;
    }

    private static function day(Carbon $moment): Carbon
    {
        return $moment->copy()->timezone('Europe/Sofia')->startOfDay();
    }
}
