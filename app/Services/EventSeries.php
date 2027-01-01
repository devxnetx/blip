<?php

namespace App\Services;

use App\Models\Pin;
use App\Support\PinPage;
use Illuminate\Support\Collection;

/**
 * One event on many dates: a play that is given five times, a class each Sunday, or a festival whose organiser posts
 * every film as an event, like „Водопроводчикът | МЕНАР 2027 | Стара Загора“.
 *
 * Each date stays a pin with its own hour and page. The dates share a key, and a list or the map shows one card for it.
 */
class EventSeries
{
    private const FESTIVAL = '/фест|fest|20\d\d/ui';

    private const FESTIVAL_PINS = 3;

    private const FESTIVAL_DAYS = 45;

    /**
     * @return int How many series there are
     */
    public static function label(): int
    {
        $cities = PinPage::directory();
        $byCity = Pin::query()
            ->whereNotNull('source')->where('source', '!=', '')
            ->whereNotNull('starts_at')->whereNotNull('latitude')
            ->whereNull('suppressed_at')->where('expires_at', '>', now())
            ->orderBy('starts_at')->orderBy('id')->get()
            ->groupBy(fn (Pin $pin): string => PinPage::cityFor($pin, $cities)['name'] ?? '');
        $labels = [];

        foreach ($cities as $city) {
            if ($byCity->has($city['name'])) {
                $labels += self::inCity($byCity[$city['name']], $city);
            }
        }

        foreach ($byCity->flatten() as $pin) {
            [$key, $name] = $labels[$pin->id] ?? [null, null];

            if ($pin->series_key !== $key || $pin->series_name !== $name) {
                $pin->forceFill(['series_key' => $key, 'series_name' => $name])->saveQuietly();
            }
        }

        return count(array_unique(array_column($labels, 0)));
    }

    /**
     * @param  Collection<int, Pin>  $pins
     * @param  array<string, mixed>  $city
     * @return array<int, array{0: string, 1: string}>
     */
    private static function inCity(Collection $pins, array $city): array
    {
        $labels = [];

        foreach (self::festivals($pins, $city) as [$name, $members]) {
            foreach ($members as $pin) {
                $labels[$pin->id] ??= [self::key($city, $name), mb_substr($name, 0, 80)];
            }
        }

        // The same name again, on another date. Two single words can be two different evenings.
        $same = $pins->reject(fn (Pin $pin): bool => isset($labels[$pin->id]))
            ->groupBy(fn (Pin $pin): string => implode(' ', DuplicateEvents::words(EventRuns::bareTitle((string) $pin->message), $city)));

        foreach ($same as $words => $group) {
            foreach (self::atOnePlace($group, str_contains((string) $words, ' ')) as $index => $members) {
                $name = EventRuns::bareTitle((string) $members->first()->message);

                foreach ($members as $pin) {
                    $labels[$pin->id] = [self::key($city, $words.'#'.$index), mb_substr($name, 0, 80)];
                }
            }
        }

        return $labels;
    }

    /**
     * @param  Collection<int, Pin>  $pins
     * @param  array<string, mixed>  $city
     * @return list<array{0: string, 1: Collection<int, Pin>}>
     */
    private static function festivals(Collection $pins, array $city): array
    {
        $parts = [];

        foreach ($pins as $pin) {
            foreach (self::parts((string) $pin->message) as $part) {
                if (preg_match(self::FESTIVAL, $part) !== 1 || preg_match('/\d{1,2}[.\/]\d{1,2}[.\/]/', $part) === 1) {
                    continue;
                }

                $words = DuplicateEvents::words($part, $city);

                if (preg_match('/\p{L}{3,}/u', implode(' ', $words)) === 1) {
                    $parts[implode(' ', $words)]['name'] ??= $part;
                    $parts[implode(' ', $words)]['words'] = $words;
                    $parts[implode(' ', $words)]['pins'][$pin->id] = $pin;
                }
            }
        }

        $found = [];

        foreach ($parts as $part) {
            $members = collect($part['pins'])->values();
            $days = $members->first()->starts_at->diffInDays($members->last()->starts_at, true);

            if ($members->count() < self::FESTIVAL_PINS || $days > self::FESTIVAL_DAYS) {
                continue;
            }

            // „МЕНАР филм фест 2027“ is the festival itself.
            $whole = $pins->filter(fn (Pin $pin): bool => ! $members->contains('id', $pin->id)
                && preg_match('/фест|fest/ui', (string) $pin->message) === 1
                && array_diff($part['words'], DuplicateEvents::words((string) $pin->message, $city)) === []
                && $pin->starts_at->diffInDays($members->first()->starts_at, true) <= self::FESTIVAL_DAYS);

            $found[] = [$part['name'], $members->concat($whole)];
        }

        usort($found, fn (array $left, array $right): int => $right[1]->count() <=> $left[1]->count());

        return $found;
    }

    /**
     * @param  Collection<int, Pin>  $pins
     * @return list<Collection<int, Pin>>
     */
    private static function atOnePlace(Collection $pins, bool $anywhere): array
    {
        $groups = [];

        foreach ($pins as $pin) {
            foreach ($groups as $group) {
                $first = $group->first();

                if ($anywhere || Pin::metersBetween((float) $first->latitude, (float) $first->longitude, (float) $pin->latitude, (float) $pin->longitude) <= 300) {
                    $group->push($pin);

                    continue 2;
                }
            }

            $groups[] = collect([$pin]);
        }

        return array_values(array_filter($groups, fn (Collection $group): bool => $group->count() > 1));
    }

    /**
     * @return list<string>
     */
    private static function parts(string $title): array
    {
        $parts = array_map(trim(...), preg_split('/\s*[|•]\s*|\s+[–—-]\s+|:\s+/u', $title) ?: []);

        return count($parts) < 2 ? [] : array_values(array_filter($parts, fn (string $part): bool => $part !== ''));
    }

    /**
     * @param  array<string, mixed>  $city
     */
    private static function key(array $city, string $name): string
    {
        return $city['slug'].'-'.substr(md5($name), 0, 12);
    }
}
