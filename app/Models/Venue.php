<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'oink_id',
    'name',
    'slug',
    'url',
    'description',
    'rating',
    'reviews_count',
    'categories',
    'city',
    'district',
    'address',
    'postal_code',
    'latitude',
    'longitude',
    'hours',
    'photos',
    'price_level',
    'features',
    'email',
    'website',
    'facebook',
    'instagram',
    'phone',
    'phone_type',
    'phone_visible',
    'claimed',
    'operational_status',
    'ranking',
    'ratings',
])]
class Venue extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'decimal:2',
            'reviews_count' => 'integer',
            'categories' => 'array',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'hours' => 'array',
            'photos' => 'array',
            'features' => 'array',
            'phone_visible' => 'boolean',
            'claimed' => 'boolean',
            'operational_status' => 'array',
            'ranking' => 'array',
            'ratings' => 'array',
        ];
    }

    public function categoryLabel(): string
    {
        $names = [];

        foreach ($this->categories ?? [] as $category) {
            if (is_array($category) && is_string($category['name'] ?? null) && $category['name'] !== '') {
                $names[] = $category['name'];
            }
        }

        return implode(', ', $names);
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public function hourLines(): array
    {
        $days = [
            'MO' => 'Понеделник',
            'TU' => 'Вторник',
            'WE' => 'Сряда',
            'TH' => 'Четвъртък',
            'FR' => 'Петък',
            'SA' => 'Събота',
            'SU' => 'Неделя',
        ];
        $lines = [];

        foreach ($this->hours ?? [] as $day) {
            if (! is_array($day)) {
                continue;
            }

            $label = $days[$day['dow'] ?? ''] ?? (string) ($day['dow'] ?? '');
            $slots = [];

            foreach ($day['slots'] ?? [] as $slot) {
                if (! is_array($slot)) {
                    continue;
                }

                $start = substr((string) ($slot['start_time'] ?? ''), 0, 5);
                $end = substr((string) ($slot['end_time'] ?? ''), 0, 5);
                if ($start !== '' && $end !== '') {
                    $slots[] = $start.'–'.$end;
                }
            }

            $lines[] = [$label, $slots === [] ? 'Затворено' : implode(', ', $slots)];
        }

        return $lines;
    }

    /**
     * @return array{id: int, name: string, latitude: float, longitude: float, category: string, photo: ?string, open: ?string}
     */
    public function toMapPoint(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'category' => $this->categoryLabel(),
            'photo' => $this->pinPhoto(),
            'open' => $this->openLabel(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toMapDetail(): array
    {
        return [
            ...$this->toMapPoint(),
            'city' => $this->city,
            'district' => $this->district,
            'address' => $this->address,
            'phone' => $this->phone,
            'rating' => $this->rating,
            'reviews' => $this->reviews_count,
            'price_level' => $this->price_level,
            'description' => $this->description,
            'photos' => $this->galleryPhotos(),
            'hours' => $this->hourLines(),
            'website' => $this->website,
            'instagram' => $this->instagram,
            'facebook' => $this->facebook,
            'url' => $this->url,
        ];
    }

    public function pinPhoto(): ?string
    {
        return $this->bestPhotos(false)[0] ?? null;
    }

    /**
     * @return list<string>
     */
    public function galleryPhotos(): array
    {
        return $this->bestPhotos(true);
    }

    /**
     * Oink marks some places permanently closed. Others list a week with no opening hours,
     * which the map showed as closed every day.
     */
    public static function isClosedForever(mixed $operational, mixed $hours): bool
    {
        $venue = new self;
        $venue->operational_status = is_array($operational) ? $operational : null;
        $venue->hours = is_array($hours) ? $hours : [];

        return $venue->closedForever();
    }

    public function closedForever(): bool
    {
        $status = $this->operational_status['status']['key_name'] ?? null;
        if ($status === 'PERMANENTLY_CLOSED') {
            return true;
        }

        $hours = $this->hours;
        if (! is_array($hours) || $hours === []) {
            return false;
        }

        $days = 0;
        foreach ($hours as $day) {
            if (! is_array($day)) {
                continue;
            }
            $days++;
            foreach ($day['slots'] ?? [] as $slot) {
                if (! is_array($slot)) {
                    continue;
                }
                $start = $this->minutes($slot['start_time'] ?? null);
                $end = $this->minutes($slot['end_time'] ?? null);
                if ($start !== null && $end !== null && $start !== $end) {
                    return false;
                }
            }
        }

        return $days > 0;
    }

    public function openLabel(?CarbonInterface $now = null): ?string
    {
        $slots = $this->slotsByDay();
        if ($slots === []) {
            return null;
        }

        $now = ($now ?? now())->copy()->timezone('Europe/Sofia');
        $days = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];
        $today = $days[$now->dayOfWeekIso - 1];
        $minute = ($now->hour * 60) + $now->minute;
        $close = $this->closesAt($today, $minute, $slots, $days);

        if ($close !== null) {
            return 'Отворено до '.$this->clock($close);
        }

        $next = $this->opensNext($today, $minute, $slots, $days);
        if ($next === null) {
            return null;
        }

        if ($next['delta'] <= 360) {
            return 'Отваря след '.$this->wait($next['delta']);
        }

        $when = $this->clock($next['start']);
        if ($next['add'] === 0) {
            return 'Отваря в '.$when;
        }
        if ($next['add'] === 1) {
            return 'Отваря утре в '.$when;
        }

        $names = [
            'MO' => 'понеделник',
            'TU' => 'вторник',
            'WE' => 'сряда',
            'TH' => 'четвъртък',
            'FR' => 'петък',
            'SA' => 'събота',
            'SU' => 'неделя',
        ];

        return 'Отваря в '.$names[$next['day']].' в '.$when;
    }

    /**
     * One URL per picture. The pin prefers the medium size. The gallery prefers large.
     *
     * @return list<string>
     */
    private function bestPhotos(bool $large): array
    {
        $best = [];
        $order = [];

        foreach ($this->photos ?? [] as $photo) {
            if (! is_string($photo) || ! str_starts_with($photo, 'https://')) {
                continue;
            }

            $key = preg_replace('/_(?:small|medium|large)(?=\.[a-z0-9]+$)/i', '', $photo) ?? $photo;
            $rank = 1;
            if (str_contains($photo, '_large.')) {
                $rank = $large ? 3 : 2;
            } elseif (str_contains($photo, '_medium.')) {
                $rank = $large ? 2 : 3;
            }

            if (! isset($best[$key])) {
                $order[] = $key;
                $best[$key] = ['url' => $photo, 'rank' => $rank];
            } elseif ($rank > $best[$key]['rank']) {
                $best[$key] = ['url' => $photo, 'rank' => $rank];
            }
        }

        $urls = [];
        foreach ($order as $key) {
            $urls[] = $best[$key]['url'];
        }

        return $urls;
    }

    /**
     * @return array<string, list<array{0: int, 1: int}>>
     */
    private function slotsByDay(): array
    {
        $days = [];

        foreach ($this->hours ?? [] as $day) {
            if (! is_array($day) || ! is_string($day['dow'] ?? null) || $day['dow'] === '') {
                continue;
            }

            foreach ($day['slots'] ?? [] as $slot) {
                if (! is_array($slot)) {
                    continue;
                }

                $start = $this->minutes($slot['start_time'] ?? null);
                $end = $this->minutes($slot['end_time'] ?? null);
                if ($start === null || $end === null || $start === $end) {
                    continue;
                }

                $days[$day['dow']][] = [$start, $end];
            }
        }

        foreach ($days as $dow => $ranges) {
            usort($ranges, fn (array $a, array $b) => $a[0] <=> $b[0]);
            $days[$dow] = $ranges;
        }

        return $days;
    }

    /**
     * @param  array<string, list<array{0: int, 1: int}>>  $slots
     * @param  list<string>  $days
     */
    private function closesAt(string $today, int $minute, array $slots, array $days): ?int
    {
        $index = array_search($today, $days, true);
        $yesterday = $days[($index + 6) % 7];

        foreach ($slots[$yesterday] ?? [] as [$start, $end]) {
            if ($end < $start && $minute < $end) {
                return $end;
            }
        }

        foreach ($slots[$today] ?? [] as [$start, $end]) {
            $openNow = ($end > $start && $minute >= $start && $minute < $end)
                || ($end < $start && $minute >= $start);
            if ($openNow) {
                return $end;
            }
        }

        return null;
    }

    /**
     * @param  array<string, list<array{0: int, 1: int}>>  $slots
     * @param  list<string>  $days
     * @return array{delta: int, start: int, add: int, day: string}|null
     */
    private function opensNext(string $today, int $minute, array $slots, array $days): ?array
    {
        $index = array_search($today, $days, true);

        // Day 7 is today again, for a place that opens once a week.
        for ($add = 0; $add <= 7; $add++) {
            $day = $days[($index + $add) % 7];

            foreach ($slots[$day] ?? [] as [$start]) {
                if ($add === 0 && $start <= $minute) {
                    continue;
                }

                return [
                    'delta' => ($add * 1440) + $start - $minute,
                    'start' => $start,
                    'add' => $add,
                    'day' => $day,
                ];
            }
        }

        return null;
    }

    private function minutes(mixed $value): ?int
    {
        if (! is_string($value) || ! preg_match('/^(\d{2}):(\d{2})/', $value, $match)) {
            return null;
        }

        $hour = (int) $match[1];
        $minute = (int) $match[2];
        if ($hour > 23 || $minute > 59) {
            return null;
        }

        return ($hour * 60) + $minute;
    }

    private function clock(int $minutes): string
    {
        $minutes %= 1440;

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function wait(int $minutes): string
    {
        if ($minutes < 60) {
            return max(1, $minutes).' мин';
        }

        $hours = intdiv($minutes, 60);
        if ($minutes % 60 >= 30) {
            $hours++;
        }

        return $hours === 1 ? '1 час' : $hours.' часа';
    }
}
