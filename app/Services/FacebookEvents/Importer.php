<?php

namespace App\Services\FacebookEvents;

use App\Models\Category;
use App\Models\Device;
use App\Models\FacebookRead;
use App\Models\Pin;
use App\Services\DuplicateEvents;
use App\Services\EventRuns;
use App\Services\ImportHalted;
use App\Services\SportenKalendar\NominatimGeocoder;
use App\Support\PinPage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Facebook events of every map city. A list costs one credit, and so does one event.
 *
 * A list is read first. An event that is already on the map, was looked at before, or came from another source is
 * left alone. Only a new one, or one whose hour changed, is read in full.
 */
class Importer
{
    public const SOURCE = 'facebook';

    private const ZONE = 'Europe/Sofia';

    private const NEAR_CITY_METERS = 25000;

    /** How far ahead a full read goes. */
    private const DEEP_DAYS = 240;

    /** The daily read looks at the coming week, and at one later week, another one each day. */
    private const LATER_WEEKS = 16;

    private const MORE_WORDS = ['концерт', 'парти', 'театър', 'фестивал', 'работилница', 'изложба'];

    private const ABROAD = '/\b(greece|romania|serbia|macedonia|turkey|türkiye|germany|austria|spain|italy|france|united kingdom|united states|usa|cyprus|hungary|croatia|albania|гърция|румъния|сърбия|македония|турция|германия|кипър)\b/ui';

    /** „Търсим обекти, теракот, фаянс“ is an advert that somebody posted as an event. */
    private const ADVERT = '/^\P{L}*(т[ъь]рс(я|им|и се)|продава(м|ме)?|купува(м|ме)|предлага(м|ме)|под наем|дава(м|ме)? под наем)(?!\p{L})/ui';

    public function __construct(private Client $events, private NominatimGeocoder $geocoder) {}

    private string $hash = '';

    private int $credits = 0;

    /** @var array{upcoming: int, current: int, unassigned: int, skipped: int, hidden: int} */
    private array $counts = ['upcoming' => 0, 'current' => 0, 'unassigned' => 0, 'skipped' => 0, 'hidden' => 0];

    /** @var array<string, true> */
    private array $seen = [];

    /** @var array<string, list<array{words: list<string>, start: int}>>|null */
    private ?array $elsewhere = null;

    /** @var (callable(string): void)|null */
    private $progress = null;

    /**
     * @param  string|null  $slug  One city, or every city
     * @param  int  $credits  The most that this run may spend
     * @param  bool  $deep  Read the whole coming year, not the daily part of it
     * @param  array{0: int, 1: int}  $lane  Every n-th city, counted from the first number
     * @param  (callable(string): void)|null  $progress
     * @return array{upcoming: int, current: int, unassigned: int, skipped: int, hidden: int}
     */
    public function run(?string $slug, int $credits, bool $deep = false, ?callable $progress = null, array $lane = [0, 1]): array
    {
        $this->begin($credits, $progress);
        $cities = $slug === null || $slug === '' ? $this->cities() : [$this->cityBySlug($slug)];

        try {
            foreach ($this->longestUnread($cities, $lane, $deep || count($cities) === 1) as $city) {
                if (! $this->canSpend()) {
                    $this->say(sprintf('BUDGET %s and the rest wait for the next run', $city['name']));

                    break;
                }

                $before = [$this->events->spent, array_sum($this->counts) - $this->counts['skipped']];
                $this->cityPage($city, $deep);
                $this->searches($city, $deep);

                // A city that the credits did not finish is not read yet, and is the first one tomorrow.
                if ($this->canSpend()) {
                    Cache::put('facebook-city-read:'.$city['city_id'], now()->getTimestamp(), now()->addDays(60));
                }

                $this->say(sprintf(
                    'CITY %s saved=%d credits=%d',
                    $city['name'],
                    array_sum($this->counts) - $this->counts['skipped'] - $before[1],
                    $this->events->spent - $before[0],
                ));
            }
        } catch (RuntimeException $exception) {
            throw new ImportHalted($exception->getMessage(), $this->counts);
        }

        $this->finish();

        return $this->counts;
    }

    /**
     * Read the saved events again, one credit each. For pins from an older reader.
     *
     * @param  (callable(string): void)|null  $progress
     * @return array{upcoming: int, current: int, unassigned: int, skipped: int, hidden: int}
     */
    public function refresh(int $credits, ?callable $progress = null, bool $old = false): array
    {
        $this->begin($credits, $progress);
        $pins = Pin::query()->where('source', self::SOURCE)->whereNull('suppressed_at')
            ->where('expires_at', '>', now())
            ->when($old, fn ($query) => $query->whereNotIn('external_id', FacebookRead::query()->where('outcome', '!=', 'known')->select('external_id')))
            ->orderBy('starts_at')->get();

        try {
            foreach ($pins as $pin) {
                if (! $this->canSpend()) {
                    break;
                }

                $this->read(['id' => (string) $pin->external_id, 'name' => (string) $pin->message, 'start' => null, 'image' => null], null);
            }
        } catch (RuntimeException $exception) {
            throw new ImportHalted($exception->getMessage(), $this->counts);
        }

        $this->finish();

        return $this->counts;
    }

    /**
     * The cities of one lane, and first the one that waits longest. So the credits of a day never leave out the same city.
     * A lane owns its cities, because the lanes start together and would sort by what the others change.
     *
     * @param  list<array<string, mixed>>  $cities
     * @param  array{0: int, 1: int}  $lane
     * @param  bool  $all  Also the cities whose turn is tomorrow
     * @return list<array<string, mixed>>
     */
    private function longestUnread(array $cities, array $lane, bool $all): array
    {
        $own = array_values(array_filter($cities, fn (int $index): bool => $index % $lane[1] === $lane[0], ARRAY_FILTER_USE_KEY));
        $read = [];

        foreach ($own as $city) {
            $read[$city['city_id']] = (int) Cache::get('facebook-city-read:'.$city['city_id'], 0);
        }

        if (! $all) {
            $own = array_values(array_filter(
                $own,
                fn (array $city): bool => $this->isTurnOf($city, $cities, $read[$city['city_id']]),
            ));
        }

        usort($own, fn (array $left, array $right): int => $read[$left['city_id']] <=> $read[$right['city_id']]);

        return $own;
    }

    /**
     * The big cities are read every night. Of the others, one half is read tonight and one half tomorrow.
     *
     * @param  array<string, mixed>  $city
     * @param  list<array<string, mixed>>  $cities
     */
    private function isTurnOf(array $city, array $cities, int $read): bool
    {
        if (self::isDaily($city)) {
            return true;
        }

        // A city that missed its night does not wait for the next one.
        if ($read < now()->subHours(60)->getTimestamp()) {
            return true;
        }

        $place = (int) array_search($city['city_id'], array_column($cities, 'city_id'), true);

        // Four in a row share a half, so each of the four lanes has cities on both nights.
        return (intdiv($place, 4) + self::dayNumber()) % 2 === 0;
    }

    /**
     * @param  array<string, mixed>  $city
     */
    private static function isDaily(array $city): bool
    {
        return in_array($city['name'], (array) config('blip.facebook_daily_cities', []), true);
    }

    private static function dayNumber(): int
    {
        return intdiv((int) now(self::ZONE)->startOfDay()->utcOffset() * 60 + now(self::ZONE)->startOfDay()->getTimestamp(), 86400);
    }

    private function begin(int $credits, ?callable $progress): void
    {
        $this->hash = hash('sha256', 'kostaa-import:facebook');
        Device::record($this->hash, 'Facebook събития');
        $this->eventCategory();
        $this->credits = $credits;
        $this->progress = $progress;
        $this->events->log = $progress;
        $this->counts = ['upcoming' => 0, 'current' => 0, 'unassigned' => 0, 'skipped' => 0, 'hidden' => 0];
        $this->seen = [];
        $this->elsewhere = null;
        $this->events->spent = 0;
    }

    private function finish(): void
    {
        // What was read long ago and is over says nothing any more.
        FacebookRead::query()->where('updated_at', '<', now()->subDays(400))->delete();
        $this->say(sprintf('CREDITS spent=%d left=%s', $this->events->spent, $this->events->left ?? '?'));
    }

    private function canSpend(): bool
    {
        return $this->events->spent < $this->credits
            && ($this->events->left === null || $this->events->left > 0);
    }

    private function say(string $line): void
    {
        if ($this->progress !== null) {
            ($this->progress)($line);
        }
    }

    /**
     * The page „Събития в София“. Facebook fills it for the big cities only, so an empty one is left alone for a week.
     *
     * @param  array<string, mixed>  $city
     */
    private function cityPage(array $city, bool $deep): void
    {
        $key = 'facebook-empty-city:'.$city['city_id'];

        if (Cache::get($key) !== null) {
            return;
        }

        $cursor = null;
        $found = 0;
        $dry = 0;

        for ($page = 1; $page <= ($deep ? 40 : 12) && $this->canSpend(); $page++) {
            $answer = $this->events->city($city, $cursor);
            $found += count($answer['rows']);
            $dry = $this->take($answer['rows'], $city, true) > 0 ? 0 : $dry + 1;
            $cursor = $answer['cursor'];

            if ($cursor === null || $dry >= ($deep ? 4 : 2)) {
                break;
            }
        }

        if ($found === 0) {
            Cache::put($key, true, now()->addDays(7));
        }
    }

    /**
     * @param  array<string, mixed>  $city
     */
    private function searches(array $city, bool $deep): void
    {
        $today = now(self::ZONE)->startOfDay();
        // „veliko-tarnovo-bulgaria“ in the address is the name that Facebook itself uses.
        $latin = preg_match('#/explore/(.+)-bulgaria/#', (string) $city['url'], $match) === 1 ? ucwords(str_replace('-', ' ', $match[1])) : (string) $city['query'];

        if ($deep) {
            // Weeks at first, then months. One answer that Facebook cuts short costs only its own days.
            $edges = [0, 7, 14, 21, 28, 45, 60, 90, 120, 150, 180, self::DEEP_DAYS];

            foreach (range(0, count($edges) - 2) as $index) {
                $from = $today->copy()->addDays($edges[$index]);
                $to = $today->copy()->addDays($edges[$index + 1] - 1);
                $this->search((string) $city['name'], $city, $from, $to);
                // Without the city of Facebook: an event that names its city only in words.
                $this->search((string) $city['name'], null, $from, $to, $city);
                $this->search($latin, $city, $from, $to);
            }

            foreach (self::MORE_WORDS as $word) {
                $this->search($word, $city, $today, $today->copy()->addDays(45));
                $this->search($word, $city, $today->copy()->addDays(46), $today->copy()->addDays(self::DEEP_DAYS));
            }

            return;
        }

        // Counted in reads of this city. By the date, a city of every second night would get only the even weeks.
        $day = self::isDaily($city) ? self::dayNumber() : intdiv(self::dayNumber(), 2);
        $week = $today->copy()->addDays(7 * (1 + $day % self::LATER_WEEKS));
        // „Varna“ finds more than „Варна“, and each of them finds what the other does not.
        $this->search($latin, $city, $today, $today->copy()->addDays(6));
        $this->search($latin, $city, $week, $week->copy()->addDays(6));

        if ($day % 2 === 0) {
            $this->search((string) $city['name'], $city, $today, $today->copy()->addDays(13));
        } else {
            $this->search((string) $city['name'], null, $today, $today->copy()->addDays(13), $city);
        }
    }

    /**
     * A search shows seven events and refuses the next page. When there are more, the days are halved.
     *
     * @param  array<string, mixed>|null  $in
     * @param  array<string, mixed>|null  $city
     */
    private function search(string $words, ?array $in, Carbon $from, Carbon $to, ?array $city = null, ?bool $again = null): void
    {
        if (! $this->canSpend()) {
            return;
        }

        // The name of a city has to find something in it. „театър“ in a small town does not.
        $again ??= ! in_array($words, self::MORE_WORDS, true);
        $answer = $this->events->search($words, $from->toDateString(), $to->toDateString(), $in);
        $days = (int) round($from->diffInDays($to));

        // Nothing at all in a week or more is sometimes a hiccup of Facebook.
        if ($answer['rows'] === [] && $days >= 5 && $again && $this->canSpend()) {
            $this->search($words, $in, $from, $to, $city, false);

            return;
        }

        $this->take($answer['rows'], $in ?? $city, $in !== null);

        if ($answer['cursor'] === null || $answer['rows'] === [] || $days < 1) {
            return;
        }

        $middle = $from->copy()->addDays(intdiv($days, 2));
        $this->search($words, $in, $from, $middle, $city);
        $this->search($words, $in, $middle->copy()->addDay(), $to, $city);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $city
     * @param  bool  $there  Facebook itself put these in the city
     * @return int How many were not known
     */
    private function take(array $rows, array $city, bool $there): int
    {
        $new = 0;

        foreach ($rows as $row) {
            if (isset($this->seen[$row['id']])) {
                continue;
            }

            if ($this->known($row, $city)) {
                $this->seen[$row['id']] = true;

                continue;
            }

            if (! $this->canSpend()) {
                break;
            }

            $this->seen[$row['id']] = true;
            $new++;
            $this->read($row, $city, $there);
        }

        return $new;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $city
     */
    private function known(array $row, array $city): bool
    {
        $start = $row['start'];
        $read = FacebookRead::query()->find($row['id']);
        $same = fn (?Carbon $moment): bool => $start === null || ($moment !== null && abs($moment->getTimestamp() - $start) < 60);

        if ($read !== null) {
            // An event elsewhere stays there. Another hour, or the next week of a class, is worth a credit.
            return in_array($read->outcome, ['elsewhere', 'online'], true) || $same($read->starts_at);
        }

        $pin = Pin::query()->where('source', self::SOURCE)->where('external_id', $row['id'])->first();

        if ($pin !== null && ($pin->suppressed_at !== null || $same($pin->starts_at))) {
            $this->remember($row['id'], $start, 'known');

            return true;
        }

        if ($row['online'] || preg_match(self::ADVERT, (string) $row['name']) === 1) {
            $this->remember($row['id'], $start, $row['online'] ? 'online' : 'advert');

            return true;
        }

        if ($pin === null && $start !== null && $this->fromAnotherSource((string) $row['name'], $start, $city)) {
            $this->remember($row['id'], $start, 'duplicate');
            $this->say('duplicate '.$row['id'].' '.$row['name']);

            return true;
        }

        return false;
    }

    /**
     * The same name in the same city within two hours, from a ticket seller or a calendar.
     *
     * @param  array<string, mixed>  $city
     */
    private function fromAnotherSource(string $name, int $start, array $city): bool
    {
        $places = PinPage::directory();

        if ($this->elsewhere === null) {
            $this->elsewhere = [];
            $pins = Pin::query()->whereNotNull('source')->where('source', '!=', '')->where('source', '!=', self::SOURCE)
                ->whereNull('suppressed_at')->whereNotNull('starts_at')->whereNotNull('latitude')->where('expires_at', '>', now())->get();

            foreach ($pins as $pin) {
                $place = PinPage::cityFor($pin, $places);

                if ($place !== null) {
                    $this->elsewhere[$place['name']][] = [
                        'words' => DuplicateEvents::words((string) $pin->message, $place),
                        'start' => $pin->starts_at->getTimestamp(),
                    ];
                }
            }
        }

        $place = collect($places)->firstWhere('name', $city['name']);

        if ($place === null) {
            return false;
        }

        $words = DuplicateEvents::words($name, $place);

        foreach ($this->elsewhere[$place['name']] ?? [] as $other) {
            if (count($words) > 1 && $other['words'] === $words && abs($other['start'] - $start) <= 7200) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>|null  $city
     */
    private function read(array $row, ?array $city, bool $there = false): void
    {
        $data = $this->events->event($row['id']);
        $event = $data === null ? null : EventRecord::from($data, $row);

        if ($event === null) {
            // Facebook was busy, or the event is not public. It is asked for again another day.
            $this->counts['skipped']++;
            $this->say('closed '.$row['id'].' '.$row['name']);

            return;
        }

        $start = $row['start'] ?? $event->startsAt->getTimestamp();

        if ($event->online) {
            $outcome = 'online';
        } elseif (! $this->inBulgaria($event, $city, $there)) {
            $outcome = 'elsewhere';
        } else {
            $this->locate($event, $city);
            $outcome = $this->store($event, $this->hash) ?? 'skipped';
        }

        $this->remember($event->id, $start, $outcome);
        $this->counts[isset($this->counts[$outcome]) ? $outcome : 'skipped']++;
        $this->say(sprintf(
            '%s %s %s | %s > %s | %s',
            $outcome,
            $event->id,
            $event->title,
            $event->startsAt->copy()->timezone(self::ZONE)->format('d.m.Y H:i'),
            $event->endsAt->copy()->timezone(self::ZONE)->format('d.m.Y H:i'),
            $event->cityLabel ?? $event->address ?? $event->venue ?? 'no place',
        ));
    }

    private function remember(string $id, ?int $start, string $outcome): void
    {
        FacebookRead::query()->updateOrCreate(['external_id' => $id], [
            'starts_at' => $start === null ? null : Carbon::createFromTimestampUTC($start),
            'outcome' => $outcome,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $city
     */
    private function inBulgaria(ParsedEvent $event, ?array $city, bool $there): bool
    {
        $label = trim(($event->cityLabel ?? '').' | '.($event->address ?? '').' | '.($event->venue ?? ''), ' |');

        if (preg_match('/bulgaria|българия/ui', $label) === 1) {
            return true;
        }

        // „Varna, Illinois“. Facebook writes the country, or the state, after the comma.
        if (str_contains((string) $event->cityLabel, ',') || preg_match(self::ABROAD, $label) === 1) {
            return false;
        }

        foreach ($this->cities() as $known) {
            if (self::names($label, $known) || ($event->latitude !== null && $event->longitude !== null
                && Pin::metersBetween($event->latitude, $event->longitude, (float) $known['latitude'], (float) $known['longitude']) <= self::NEAR_CITY_METERS)) {
                return true;
            }
        }

        // No place at all: the city has to be in the name or in the text. The team puts such a pin on the map by hand.
        return $event->latitude === null && $event->cityLabel === null && $event->address === null
            && ($there || $city === null || self::names($event->title.' '.$event->description, $city));
    }

    /**
     * @param  array<string, mixed>  $city
     */
    private static function names(string $text, array $city): bool
    {
        foreach ($city['match'] ?? [] as $needle) {
            if ((string) $needle !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote((string) $needle, '/').'(?![\p{L}\p{N}])/ui', $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Facebook knows the address of some places, but not where it is.
     *
     * @param  array<string, mixed>|null  $city
     */
    private function locate(ParsedEvent $event, ?array $city): void
    {
        if ($event->latitude !== null && $event->longitude !== null) {
            return;
        }

        $event->latitude = $event->longitude = null;
        $town = trim((string) preg_replace('/,.*$/u', '', $event->cityLabel ?? '')) ?: ($city['name'] ?? '');
        $bare = fn (?string $text): bool => trim((string) preg_replace('/bulgaria|българия|[\s,.\d]|гр(?=\.)/ui', '', str_ireplace([$town, ...($city['match'] ?? [])], '', (string) $text))) === '';

        // „Стара Загора, България“ is not a place for a pin.
        if ($town === '' || ($bare($event->address) && $bare($event->venue))) {
            return;
        }

        $point = $this->geocoder->locate($bare($event->address) ? $town : $event->address, $bare($event->venue) ? null : $event->venue);

        if ($point === null || ($city !== null && Pin::metersBetween($point['latitude'], $point['longitude'], (float) $city['latitude'], (float) $city['longitude']) > 2 * self::NEAR_CITY_METERS)) {
            return;
        }

        $event->latitude = $point['latitude'];
        $event->longitude = $point['longitude'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cities(): array
    {
        return array_values(array_filter(
            (array) config('blip.facebook_cities', []),
            fn (mixed $row): bool => is_array($row) && is_string($row['url'] ?? null) && is_string($row['city_id'] ?? null),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function cityBySlug(string $slug): array
    {
        $needle = mb_strtolower(trim($slug));

        foreach ($this->cities() as $city) {
            $name = mb_strtolower((string) ($city['name'] ?? ''));
            $url = (string) ($city['url'] ?? '');

            if ($needle !== '' && ($needle === $name || preg_match('#/events/explore/'.preg_quote($needle, '#').'-bulgaria/\d+#', $url) === 1)) {
                return $city;
            }
        }

        throw new RuntimeException('That city is not on the map.');
    }

    private function store(ParsedEvent $event, string $deviceHash): ?string
    {
        $existing = Pin::query()
            ->where('source', self::SOURCE)
            ->where('external_id', $event->id)
            ->first();
        $joined = false;

        if ($existing === null) {
            $existing = $this->runPin($event);
            $joined = $existing !== null;
        }

        if (! $joined) {
            EventRuns::widen($event, $existing);
        }

        $now = now();
        $run = $existing?->run_ends_at !== null && $existing->run_ends_at->isFuture();

        if ($existing?->suppressed_at !== null || $event->online) {
            return 'skipped';
        }

        if ($event->canceled || $event->endsAt->lessThanOrEqualTo($now)) {
            // One finished or cancelled day does not end a run that still has a later day.
            if ($existing === null || $joined || $run || $existing->expires_at === null || ! $existing->expires_at->isFuture()) {
                return 'skipped';
            }

            $existing->forceFill(['expires_at' => $now])->save();

            return 'hidden';
        }

        if ($event->startsAt->greaterThan($now->copy()->addYear())) {
            return 'skipped';
        }

        $minutes = (int) round(($event->endsAt->getTimestamp() - $event->startsAt->getTimestamp()) / 60);
        $minutes = max(1, min(65535, $minutes));
        $startsAt = $event->startsAt->copy();
        $expiresAt = $minutes === 65535 && $event->endsAt->greaterThan($event->startsAt->copy()->addMinutes(65535))
            ? $event->startsAt->copy()->addMinutes(65535)
            : $event->endsAt->copy();

        if ($joined) {
            if ($existing->starts_at !== null && $existing->starts_at->lt($startsAt)) {
                $startsAt = $existing->starts_at->copy();
            }

            if ($existing->expires_at !== null && $existing->expires_at->gt($expiresAt)) {
                $expiresAt = $existing->expires_at->copy();
            }

            $minutes = max(1, min(65535, (int) round(($expiresAt->getTimestamp() - $startsAt->getTimestamp()) / 60)));
        }

        $point = null;

        if ($existing?->placed_manually) {
            $point = [
                'latitude' => $existing->latitude,
                'longitude' => $existing->longitude,
            ];
        } elseif ($event->latitude !== null && $event->longitude !== null) {
            $point = [
                'latitude' => $event->latitude,
                'longitude' => $event->longitude,
            ];
        }

        $kind = Pin::KIND_UNASSIGNED;
        $outcome = 'unassigned';

        if ($point !== null && $startsAt->isFuture()) {
            $kind = Pin::KIND_UPCOMING;
            $outcome = 'upcoming';
        } elseif ($point !== null) {
            $kind = Pin::KIND_NORMAL;
            $outcome = 'current';
        }

        $attributes = [
            'device_hash' => $existing->device_hash ?? $deviceHash,
            'message' => $event->title,
            'description' => $event->description,
            'category' => 'event',
            'kind' => $existing?->placed_manually ? $existing->kind : $kind,
            'starts_at' => $startsAt,
            'duration_minutes' => $minutes,
            'expires_at' => $expiresAt,
            'source' => self::SOURCE,
            'external_id' => $existing?->external_id ?? $event->id,
            'source_url' => $existing?->source_url ?? $event->url,
        ];

        if ($joined) {
            $attributes['run_starts_at'] = $startsAt;
            $attributes['run_ends_at'] = $expiresAt;
        }

        if ($existing?->placed_manually) {
            $attributes['latitude'] = $existing->latitude;
            $attributes['longitude'] = $existing->longitude;
            $outcome = $existing->kind === Pin::KIND_UPCOMING
                ? 'upcoming'
                : ($existing->latitude === null ? 'unassigned' : 'current');
        } elseif ($point !== null) {
            $attributes['latitude'] = $point['latitude'];
            $attributes['longitude'] = $point['longitude'];
        } else {
            $attributes['latitude'] = null;
            $attributes['longitude'] = null;
            $attributes['kind'] = Pin::KIND_UNASSIGNED;
            $outcome = 'unassigned';
        }

        if (! ($joined && $existing?->image_path)) {
            $imagePath = $this->image($event, $existing);

            if ($imagePath !== null) {
                $attributes['image_path'] = $imagePath;
            }
        }

        if ($existing === null) {
            Pin::query()->create($attributes);
        } else {
            $existing->forceFill($attributes)->save();
        }

        return $outcome;
    }

    /**
     * Another day of an event already stored under a different Facebook id.
     */
    private function runPin(ParsedEvent $event): ?Pin
    {
        $matches = Pin::query()
            ->where('source', self::SOURCE)
            ->where('message', $event->title)
            ->where('external_id', '!=', $event->id)
            ->get()
            ->filter(fn (Pin $pin): bool => SameRun::matches($pin, $event));

        $open = $matches->filter(fn (Pin $pin): bool => $pin->suppressed_at === null);

        if ($open->isNotEmpty()) {
            return SameRun::keeper($open);
        }

        return $matches->first();
    }

    private function eventCategory(): void
    {
        Category::query()->firstOrCreate(
            ['slug' => 'event'],
            [
                'name' => 'Събитие',
                'position' => ((int) Category::query()->max('position')) + 1,
                'listed' => false,
            ],
        );
    }

    private function image(ParsedEvent $event, ?Pin $existing): ?string
    {
        if ($event->imageUrl === null) {
            return null;
        }

        $key = 'facebook-image:'.$event->id;

        if ($existing?->image_path && Cache::get($key) === $event->imageUrl && Storage::disk('public')->exists($existing->image_path)) {
            return $existing->image_path;
        }

        $bytes = $this->events->image($event->imageUrl);

        if (! is_string($bytes) || strlen($bytes) < 32 || strlen($bytes) > 5_000_000) {
            return null;
        }

        $size = @getimagesizefromstring($bytes);

        // A small file can still unpack to more pixels than the server has memory for.
        if ($size !== false && $size[0] * $size[1] > 40_000_000) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $max = 1200;

        if ($width > $max || $height > $max) {
            $scale = min($max / $width, $max / $height);
            $resized = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
            imagedestroy($image);
            $image = $resized;
        }

        if ($image === false) {
            return null;
        }

        ob_start();
        imagejpeg($image, null, 82);
        $jpeg = ob_get_clean();
        imagedestroy($image);

        if (! is_string($jpeg) || $jpeg === '') {
            return null;
        }

        $path = 'pins/facebook-'.$event->id.'.jpg';

        if ($existing?->image_path && $existing->image_path !== $path) {
            $existing->deleteImage();
        }

        Storage::disk('public')->put($path, $jpeg);
        Cache::put($key, $event->imageUrl, now()->addDays(14));

        return $path;
    }
}
