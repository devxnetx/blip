<?php

namespace App\Models;

use App\Support\EventTitle;
use App\Support\PinPhoto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Throwable;

#[Fillable(['device_hash', 'message', 'description', 'category', 'kind', 'latitude', 'longitude', 'image_path', 'starts_at', 'duration_minutes', 'expires_at', 'source', 'external_id', 'source_url', 'placed_manually', 'suppressed_at'])]
class Pin extends Model
{
    public const DURATIONS = [
        '5m' => 5,
        '1h' => 60,
        '24h' => 60 * 24,
    ];

    private const STAFF_HASHES = 'pins.staff-hashes';

    public const KIND_NORMAL = 'normal';

    public const KIND_UPCOMING = 'upcoming';

    public const KIND_UNASSIGNED = 'unassigned';

    public const SAME_SPOT_METERS = 40;

    public const CATEGORIES = [
        'seeking' => 'Търся',
        'lost' => 'Загубено',
        'warning' => 'Внимание',
        'free' => 'Безплатно',
        'other' => 'Друго',
    ];

    protected $attributes = [
        'kind' => self::KIND_NORMAL,
    ];

    protected static function booted(): void
    {
        static::saved(function (Pin $pin): void {
            if (! $pin->wasRecentlyCreated && ! $pin->wasChanged('image_path')) {
                return;
            }

            try {
                PinPhoto::makeThumb($pin->image_path);
            } catch (Throwable $error) {
                // The full photo is shown until pins:make-thumbs tries again.
                report($error);
            }
        });
    }

    public static function hasActivePinNearby(string $deviceHash, float $latitude, float $longitude): bool
    {
        $pins = static::query()
            ->where('device_hash', $deviceHash)
            ->where('expires_at', '>', now())
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get(['latitude', 'longitude']);

        foreach ($pins as $pin) {
            if ($pin->latitude === null || $pin->longitude === null) {
                continue;
            }
            if (static::metersBetween($latitude, $longitude, $pin->latitude, $pin->longitude) <= static::SAME_SPOT_METERS) {
                return true;
            }
        }

        return false;
    }

    public static function metersBetween(float $fromLat, float $fromLng, float $toLat, float $toLng): float
    {
        $earth = 6371000;
        $latDelta = deg2rad($toLat - $fromLat);
        $lngDelta = deg2rad($toLng - $fromLng);
        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($fromLat)) * cos(deg2rad($toLat)) * sin($lngDelta / 2) ** 2;

        return 2 * $earth * asin(min(1, sqrt($a)));
    }

    public static function parseStartsAt(?string $value, string $field = 'starts_at'): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $value = trim($value);

        try {
            if (preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', $value)) {
                return Carbon::parse($value)->utc();
            }

            return Carbon::parse($value, 'Europe/Sofia')->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                $field => 'Датата не е разпозната.',
            ]);
        }
    }

    /**
     * @return array{kind: string, starts_at: ?Carbon, duration_minutes: int, expires_at: Carbon}
     */
    public static function locatedSchedule(string $kind, ?Carbon $startsAt, string $duration): array
    {
        $minutes = self::DURATIONS[$duration] ?? null;

        if ($minutes === null) {
            throw ValidationException::withMessages([
                'duration' => 'Избери колко да стои пинът.',
            ]);
        }

        if ($kind === self::KIND_UPCOMING) {
            if ($startsAt === null) {
                throw ValidationException::withMessages([
                    'starts_at' => 'Избери кога започва.',
                ]);
            }
            if ($startsAt->lte(now())) {
                throw ValidationException::withMessages([
                    'starts_at' => 'Избери бъдеща дата.',
                ]);
            }
            if ($startsAt->gt(now()->addYear())) {
                throw ValidationException::withMessages([
                    'starts_at' => 'Датата може да е най-много след една година.',
                ]);
            }

            return [
                'kind' => self::KIND_UPCOMING,
                'starts_at' => $startsAt,
                'duration_minutes' => $minutes,
                'expires_at' => $startsAt->copy()->addMinutes($minutes),
            ];
        }

        if ($kind !== self::KIND_NORMAL) {
            throw ValidationException::withMessages([
                'kind' => 'Избери сега или предстоящо.',
            ]);
        }

        return [
            'kind' => self::KIND_NORMAL,
            'starts_at' => null,
            'duration_minutes' => $minutes,
            'expires_at' => now()->addMinutes($minutes),
        ];
    }

    /**
     * @return array{kind: string, starts_at: Carbon, duration_minutes: int, expires_at: Carbon}
     */
    public static function rangedSchedule(?Carbon $startsAt, ?Carbon $endsAt): array
    {
        if ($startsAt === null) {
            throw ValidationException::withMessages([
                'starts_at' => 'Избери от кога.',
            ]);
        }
        if ($endsAt === null) {
            throw ValidationException::withMessages([
                'ends_at' => 'Избери до кога.',
            ]);
        }
        if ($startsAt->lte(now())) {
            throw ValidationException::withMessages([
                'starts_at' => 'Избери бъдеща дата.',
            ]);
        }
        if ($startsAt->gt(now()->addYear())) {
            throw ValidationException::withMessages([
                'starts_at' => 'Датата може да е най-много след една година.',
            ]);
        }
        if ($endsAt->lte($startsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => 'Краят трябва да е след началото.',
            ]);
        }

        $minutes = (int) round(abs($startsAt->diffInMinutes($endsAt)));

        if ($minutes < 1) {
            throw ValidationException::withMessages([
                'ends_at' => 'Интервалът трябва да е поне една минута.',
            ]);
        }
        if ($minutes > 65535) {
            throw ValidationException::withMessages([
                'ends_at' => 'Интервалът може да е най-много 45 дни.',
            ]);
        }

        return [
            'kind' => self::KIND_UPCOMING,
            'starts_at' => $startsAt,
            'duration_minutes' => $minutes,
            'expires_at' => $endsAt,
        ];
    }

    /**
     * @return array{kind: string, starts_at: ?Carbon, duration_minutes: int, latitude: null, longitude: null, expires_at: Carbon}
     */
    public static function unassignedAttributes(?Carbon $startsAt, string $duration): array
    {
        $minutes = self::DURATIONS[$duration] ?? null;

        if ($minutes === null) {
            throw ValidationException::withMessages([
                'duration' => 'Избери колко да стои пинът.',
            ]);
        }

        if ($startsAt !== null) {
            if ($startsAt->gt(now()->addYear())) {
                throw ValidationException::withMessages([
                    'starts_at' => 'Датата може да е най-много след една година.',
                ]);
            }
            if ($startsAt->copy()->addMinutes($minutes)->lte(now())) {
                throw ValidationException::withMessages([
                    'starts_at' => 'Събитието вече е приключило.',
                ]);
            }
        }

        return [
            'kind' => self::KIND_UNASSIGNED,
            'starts_at' => $startsAt,
            'duration_minutes' => $minutes,
            'latitude' => null,
            'longitude' => null,
            'expires_at' => $startsAt ? $startsAt->copy()->addMinutes($minutes) : now()->addYear(),
        ];
    }

    public function assignLocation(float $latitude, float $longitude): void
    {
        if ($this->kind !== self::KIND_UNASSIGNED) {
            throw ValidationException::withMessages([
                'pin' => 'Този пин вече има място.',
            ]);
        }

        if ($this->expires_at === null || $this->expires_at->lte(now())) {
            throw ValidationException::withMessages([
                'pin' => 'Този пин вече е скрит.',
            ]);
        }

        $minutes = $this->duration_minutes ?: self::DURATIONS['1h'];

        if ($this->starts_at !== null) {
            $expires = $this->starts_at->copy()->addMinutes($minutes);
            if ($expires->lte(now())) {
                throw ValidationException::withMessages([
                    'pin' => 'Събитието вече е приключило.',
                ]);
            }
            $this->kind = $this->starts_at->isFuture() ? self::KIND_UPCOMING : self::KIND_NORMAL;
            $this->expires_at = $expires;
        } else {
            $this->kind = self::KIND_NORMAL;
            $this->starts_at = null;
            $this->expires_at = now()->addMinutes($minutes);
        }

        $this->latitude = $latitude;
        $this->longitude = $longitude;
        $this->placed_manually = true;
        $this->save();
    }

    /**
     * Move a pin that is already on the map. Importers leave a manual place alone.
     */
    public function relocate(float $latitude, float $longitude): void
    {
        if ($this->suppressed_at !== null || $this->expires_at === null || ! $this->expires_at->isFuture()) {
            throw ValidationException::withMessages([
                'pin' => 'Този пин вече е скрит.',
            ]);
        }

        if ($this->kind === self::KIND_UNASSIGNED) {
            $this->assignLocation($latitude, $longitude);

            return;
        }

        $this->latitude = $latitude;
        $this->longitude = $longitude;
        $this->placed_manually = true;
        $this->save();
    }

    public function sourceLabel(): ?string
    {
        if ($this->source === null || $this->source === '') {
            return null;
        }

        return PinImport::LABELS[$this->source] ?? $this->source;
    }

    /**
     * The nearest city on the map. A pin without coordinates has none.
     */
    public function cityName(): ?string
    {
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        $best = null;
        $bestMeters = INF;
        $cities = config('blip.facebook_cities', []);

        foreach (is_array($cities) ? $cities : [] as $city) {
            if (! is_array($city) || ! isset($city['name'], $city['latitude'], $city['longitude'])) {
                continue;
            }

            $meters = self::metersBetween(
                (float) $this->latitude,
                (float) $this->longitude,
                (float) $city['latitude'],
                (float) $city['longitude'],
            );

            if ($meters < $bestMeters) {
                $bestMeters = $meters;
                $best = (string) $city['name'];
            }
        }

        return $best;
    }

    /**
     * City for an admin street search. A pin far from every city uses Stara Zagora.
     *
     * @return array{name: string, latitude: float, longitude: float}
     */
    public function addressCity(): array
    {
        $fallback = [
            'name' => 'Стара Загора',
            'latitude' => 42.4258,
            'longitude' => 25.6345,
        ];
        $cities = config('blip.facebook_cities', []);
        $best = null;
        $bestMeters = INF;

        foreach (is_array($cities) ? $cities : [] as $city) {
            if (! is_array($city) || ! isset($city['name'], $city['latitude'], $city['longitude'])) {
                continue;
            }

            if ($city['name'] === 'Стара Загора') {
                $fallback = [
                    'name' => 'Стара Загора',
                    'latitude' => (float) $city['latitude'],
                    'longitude' => (float) $city['longitude'],
                ];
            }

            if ($this->latitude === null || $this->longitude === null) {
                continue;
            }

            $meters = self::metersBetween(
                (float) $this->latitude,
                (float) $this->longitude,
                (float) $city['latitude'],
                (float) $city['longitude'],
            );

            if ($meters < $bestMeters) {
                $bestMeters = $meters;
                $best = [
                    'name' => (string) $city['name'],
                    'latitude' => (float) $city['latitude'],
                    'longitude' => (float) $city['longitude'],
                ];
            }
        }

        if ($best !== null && $bestMeters <= 40000) {
            return $best;
        }

        return $fallback;
    }

    public function isPublic(): bool
    {
        if ($this->suppressed_at !== null) {
            return false;
        }

        return $this->kind !== self::KIND_UNASSIGNED
            && $this->latitude !== null
            && $this->longitude !== null
            && $this->expires_at !== null
            && $this->expires_at->isFuture()
            && $this->providerPinsEnabled();
    }

    /**
     * A provider switch hides every pin from that device. A phone has no switch.
     */
    private function providerPinsEnabled(): bool
    {
        if (! $this->isImported()) {
            return true;
        }

        $device = $this->relationLoaded('device')
            ? $this->device
            : Device::query()->where('device_hash', $this->device_hash)->first(['pins_enabled']);

        return $device === null || $device->showsPins();
    }

    /**
     * An event that has started is a normal pin. The end time stays on expires_at.
     */
    public static function promoteStarted(): int
    {
        return static::query()
            ->where('kind', self::KIND_UPCOMING)
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', now())
            ->update(['kind' => self::KIND_NORMAL]);
    }

    public function scopeOnMap(Builder $query): Builder
    {
        return $query
            ->where('kind', '!=', self::KIND_UNASSIGNED)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where('expires_at', '>', now())
            ->whereNull('suppressed_at')
            ->whereNotExists(function ($disabled): void {
                $disabled->selectRaw('1')
                    ->from('devices')
                    ->whereColumn('devices.device_hash', 'pins.device_hash')
                    ->where('devices.pins_enabled', false);
            });
    }

    public function scopeExceptBlocked(Builder $query, ?string $viewerHash): Builder
    {
        if ($viewerHash === null || $viewerHash === '') {
            return $query;
        }

        return $query->whereNotExists(function ($blocked) use ($viewerHash): void {
            $blocked->selectRaw('1')
                ->from('device_blocks')
                ->whereColumn('device_blocks.blocked_hash', 'pins.device_hash')
                ->where('device_blocks.blocker_hash', $viewerHash);
        });
    }

    /**
     * The pin's window overlaps the Europe/Sofia calendar day.
     * A scheduled event uses starts_at. A device note uses created_at.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function sofiaDayBounds(?Carbon $moment = null): array
    {
        $day = ($moment ?? now())->copy()->timezone('Europe/Sofia');

        return [
            $day->copy()->startOfDay()->utc(),
            $day->copy()->endOfDay()->utc(),
        ];
    }

    public function scopeOccursToday(Builder $query, ?Carbon $moment = null): Builder
    {
        [$start, $end] = self::sofiaDayBounds($moment);

        return $query->where(function (Builder $inner) use ($start, $end): void {
            $inner->where(function (Builder $scheduled) use ($start, $end): void {
                $scheduled->whereNotNull('starts_at')
                    ->where('starts_at', '<=', $end)
                    ->where('expires_at', '>', $start);
            })->orWhere(function (Builder $posted) use ($start, $end): void {
                $posted->whereNull('starts_at')
                    ->where('created_at', '<=', $end)
                    ->where('expires_at', '>', $start);
            });
        });
    }

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'starts_at' => 'datetime',
            'duration_minutes' => 'integer',
            'expires_at' => 'datetime',
            'placed_manually' => 'boolean',
            'suppressed_at' => 'datetime',
            'run_starts_at' => 'datetime',
            'run_ends_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_hash', 'device_hash');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Reply::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    /**
     * @return array{id: int, message: string, description?: ?string, category: ?string, kind: string, latitude: ?float, longitude: ?float, image_url: ?string, thumb_url: ?string, starts_at: ?string, duration_minutes: ?int, expires_at: string, created_at: string, mine: bool, replied: bool, reported: bool}
     */
    /** The name as people read it, without the city and the date that stand beside it. */
    public function title(): string
    {
        return $this->isImported() ? EventTitle::clean((string) $this->message) : (string) $this->message;
    }

    /** The name inside its series: the film without the name of the festival. */
    public function titleInSeries(): string
    {
        $own = trim((string) preg_replace('/,? '.preg_quote((string) $this->series_name, '/').'(?![\p{L}\p{N}])/u', '', $this->title()), ' ,');

        return $own === '' ? $this->title() : $own;
    }

    public function toApi(bool $mine, bool $replied = false, bool $reported = false, bool $short = false): array
    {
        return [
            'id' => $this->id,
            'message' => $this->title(),
            // A map of the whole country leaves the long texts out. Opening a pin asks for its own.
            ...($short ? [] : ['description' => $this->description]),
            'category' => $this->category,
            'imported' => $this->isImported(),
            'kind' => $this->kind,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'image_url' => $this->imageUrl(),
            'thumb_url' => $this->thumbUrl(),
            'starts_at' => $this->starts_at?->toIso8601String(),
            'duration_minutes' => $this->duration_minutes,
            'expires_at' => $this->expires_at->toIso8601String(),
            // Pins with one key are dates of one event, and a list shows one card for them.
            'series' => $this->series_key,
            'series_name' => $this->series_name,
            'created_at' => $this->created_at->toIso8601String(),
            'mine' => $mine,
            'replied' => $replied,
            'reported' => $reported,
        ];
    }

    public function isImported(): bool
    {
        return is_string($this->source) && $this->source !== '';
    }

    /**
     * A note placed by a person, not an imported event and not a staff pin.
     */
    public function isAnonymous(): bool
    {
        return ! $this->isImported() && ! $this->placedByStaff();
    }

    /** The same rule as isAnonymous(), for a query. */
    public function scopeNotAnonymous(Builder $query): Builder
    {
        return $query->where(fn (Builder $any) => $any
            ->where('source', '!=', '')
            ->orWhereIn('device_hash', self::staffHashes()));
    }

    public function placedByStaff(): bool
    {
        return in_array($this->device_hash, self::staffHashes(), true);
    }

    public static function forgetStaff(): void
    {
        Cache::memo()->forget(self::STAFF_HASHES);
    }

    /**
     * @return list<string>
     */
    private static function staffHashes(): array
    {
        // memo() keeps the answer for the whole request, so a map of 1000 pins reads the cache once.
        return Cache::memo()->remember(self::STAFF_HASHES, 300, function (): array {
            return User::query()->pluck('id')
                ->map(fn (mixed $id): string => Device::hashForAdmin((int) $id))
                ->all();
        });
    }

    public function imageUrl(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        $root = rtrim(request()->getSchemeAndHttpHost(), '/');

        if ($this->isAnonymous()) {
            return $root.'/pin-photo/'.$this->id;
        }

        return $root.'/storage/'.$this->image_path;
    }

    /**
     * The small copy of the photo, or the photo itself while there is no small copy.
     */
    public function thumbUrl(): ?string
    {
        $url = $this->imageUrl();

        $made = $url === null ? null : PinPhoto::thumbTime($this->image_path);

        if ($made === null) {
            return $url;
        }

        if ($this->isAnonymous()) {
            return $url.'?size=thumb';
        }

        return rtrim(request()->getSchemeAndHttpHost(), '/').'/storage/'.PinPhoto::thumbKey((string) $this->image_path).'?v='.$made;
    }

    public function deleteImage(): void
    {
        PinPhoto::delete($this->image_path);
    }

    /**
     * Deletes the photos of expired pins. Runs on the schedule, never while a visitor waits.
     */
    public static function pruneExpired(): int
    {
        $count = 0;

        static::query()
            ->where('expires_at', '<=', now())
            ->whereNotNull('image_path')
            ->select(['id', 'image_path'])
            ->chunkById(200, function ($pins) use (&$count): void {
                foreach ($pins as $pin) {
                    $pin->deleteImage();
                }

                // One query, and no model events: these pins left the map when they expired.
                static::query()->whereKey($pins->modelKeys())->toBase()->update(['image_path' => null]);
                $count += $pins->count();
            });

        return $count;
    }
}
