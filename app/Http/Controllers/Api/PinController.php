<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\DeviceBlock;
use App\Models\Pin;
use App\Models\Reply;
use App\Models\Report;
use App\Models\Setting;
use App\Services\Discord\CityNotifier;
use App\Services\Discord\ReportChannel;
use App\Support\LatinBulgarian;
use App\Support\MapCities;
use App\Support\PinPhoto;
use App\Support\SearchHints;
use App\Support\UpcomingHorizon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

use function Illuminate\Support\defer;

class PinController extends Controller
{
    /** Enough for the whole country in one view. A lower limit silently drops older pins. */
    private const MAP_LIMIT = 1000;

    /** The short form has no long texts, so the whole country fits in one answer for longer. */
    private const SHORT_LIMIT = 4000;

    public function index(Request $request): JsonResponse
    {
        $bounds = $request->validate([
            'north' => ['required', 'numeric', 'between:-90,90'],
            'south' => ['required', 'numeric', 'between:-90,90'],
            'east' => ['required', 'numeric', 'between:-180,180'],
            'west' => ['required', 'numeric', 'between:-180,180'],
            'period' => ['nullable', 'in:today'],
            'ahead' => ['nullable', 'integer', 'between:1,30'],
            'short' => ['nullable', 'boolean'],
        ]);
        $short = $request->boolean('short');

        if ($bounds['north'] < $bounds['south'] || $bounds['east'] < $bounds['west']) {
            throw ValidationException::withMessages([
                'bounds' => 'Границите на картата са невалидни.',
            ]);
        }

        $deviceHash = $this->optionalDeviceHash($request);

        $pins = Pin::query()
            ->onMap()
            ->whereBetween('latitude', [$bounds['south'], $bounds['north']])
            ->whereBetween('longitude', [$bounds['west'], $bounds['east']])
            ->when(($bounds['period'] ?? null) === 'today', function ($query): void {
                $query->whereNull('suppressed_at')->occursToday();
            }, function ($query) use ($deviceHash): void {
                // Nothing is cut while no city is crowded.
                if (UpcomingHorizon::crowded() === []) {
                    return;
                }

                // A person always sees their own pin, however far ahead it is.
                $query->where(function ($keep) use ($deviceHash): void {
                    $keep->where(fn ($soon) => UpcomingHorizon::apply($soon));
                    if ($deviceHash !== null) {
                        $keep->orWhere('device_hash', $deviceHash);
                    }
                });
            })
            ->when(isset($bounds['ahead']), function ($query) use ($bounds): void {
                $until = now()->addDays((int) $bounds['ahead']);
                $query->where(function ($keep) use ($until): void {
                    $keep->whereNull('starts_at')
                        ->orWhere('starts_at', '<=', $until);
                });
            })
            ->exceptBlocked($deviceHash)
            ->latest()
            ->limit($short ? self::SHORT_LIMIT : self::MAP_LIMIT)
            ->get();

        $repliedIds = collect();
        $reportedIds = collect();

        if ($deviceHash !== null && $pins->isNotEmpty()) {
            // One device answers and reports a handful of pins, so its own rows are read, not the whole map's.
            $repliedIds = Reply::query()->where('device_hash', $deviceHash)->pluck('pin_id');
            $reportedIds = Report::query()->where('device_hash', $deviceHash)->pluck('pin_id');
        }

        $pins = $pins
            ->map(fn (Pin $pin) => $pin->toApi(
                $deviceHash !== null && hash_equals($pin->device_hash, $deviceHash),
                $repliedIds->contains($pin->id),
                $reportedIds->contains($pin->id),
                $short,
            ))
            ->values();

        return response()->json(['pins' => $pins], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Cache-Control', 'private, no-store');
    }

    public function cities(): JsonResponse
    {
        return response()->json(['cities' => MapCities::counts()])
            ->header('Cache-Control', 'public, max-age=30');
    }

    public function latest(Request $request): JsonResponse
    {
        $limit = (int) $request->query('limit', 15);
        $limit = max(1, min($limit, 60));

        $pins = Pin::query()
            ->onMap()
            ->latest()
            ->limit($limit)
            ->get()
            ->map(fn (Pin $pin) => $pin->toApi(false, short: $request->boolean('short')))
            ->values();

        return response()->json(['pins' => $pins])
            ->header('Cache-Control', 'public, max-age=20');
    }

    public function search(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'here' => ['nullable', 'string', 'max:80'],
        ]);

        $needle = trim((string) ($data['q'] ?? ''));
        if ($needle === '') {
            return response()->json(['pins' => [], 'hints' => []])
                ->header('Cache-Control', 'private, no-store');
        }

        $words = array_values(array_unique(array_filter(
            preg_split('/\s+/u', $needle) ?: [],
            fn (string $word): bool => $word !== '',
        )));
        $words = array_slice($words, 0, 8);
        $terms = [];
        foreach ($words as $word) {
            foreach (LatinBulgarian::forms($word) as $form) {
                $terms[] = $form;
            }
        }
        $terms = array_values(array_unique($terms));
        $phrases = LatinBulgarian::forms($needle);

        $deviceHash = $this->optionalDeviceHash($request);
        $pins = Pin::query()
            ->onMap()
            ->whereNull('suppressed_at')
            ->where(function ($builder) use ($terms): void {
                foreach ($terms as $term) {
                    $this->orLike($builder, 'message', $term);
                    $this->orLike($builder, 'description', $term);
                }
            })
            ->exceptBlocked($deviceHash)
            ->orderByRaw($this->relevanceSql(count($phrases), count($terms)).' DESC', $this->relevanceBindings($phrases, $terms))
            ->orderBy('starts_at')
            ->limit(10)
            ->get();

        $repliedIds = collect();
        $reportedIds = collect();

        if ($deviceHash !== null && $pins->isNotEmpty()) {
            $ids = $pins->pluck('id');
            $repliedIds = Reply::query()
                ->where('device_hash', $deviceHash)
                ->whereIn('pin_id', $ids)
                ->pluck('pin_id');
            $reportedIds = Report::query()
                ->where('device_hash', $deviceHash)
                ->whereIn('pin_id', $ids)
                ->pluck('pin_id');
        }

        return response()->json([
            'pins' => $pins->map(fn (Pin $pin) => $pin->toApi(
                $deviceHash !== null && hash_equals($pin->device_hash, $deviceHash),
                $repliedIds->contains($pin->id),
                $reportedIds->contains($pin->id),
            ))->values(),
            'hints' => SearchHints::forQuery($needle, $data['here'] ?? null),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, Pin $pin): JsonResponse
    {
        $this->ensureActive($pin);

        $hash = $this->optionalDeviceHash($request);
        if ($this->hiddenFrom($hash, $pin)) {
            abort(404);
        }
        $mine = is_string($hash) && hash_equals($pin->device_hash, $hash);
        $replied = is_string($hash) && Reply::query()
            ->where('pin_id', $pin->id)
            ->where('device_hash', $hash)
            ->exists();
        $reported = is_string($hash) && Report::query()
            ->where('pin_id', $pin->id)
            ->where('device_hash', $hash)
            ->exists();

        return response()->json([
            'pin' => $pin->toApi($mine, $replied, $reported),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $deviceHash = $this->deviceHash($request);
        $device = Device::record($deviceHash);

        if ($device->isBanned()) {
            throw ValidationException::withMessages([
                'device' => 'Това устройство не може да пуска пинове.',
            ]);
        }

        $data = $request->validate([
            'message' => ['required', 'string', 'max:80'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'duration' => ['required', 'in:5m,1h,24h'],
            'kind' => ['nullable', 'in:'.Pin::KIND_NORMAL.','.Pin::KIND_UPCOMING],
            'starts_at' => ['nullable', 'string', 'max:40'],
            'category' => ['nullable', 'string', 'max:40', Rule::exists('categories', 'slug')],
            'image' => ['bail', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=4096,max_height=4096'],
        ], [
            'message.required' => 'Напиши кратко съобщение.',
            'message.max' => 'Съобщението може да е до 80 знака.',
            'kind.in' => 'Този вид пин не се пуска от телефона.',
            'category.exists' => 'Избери една от категориите.',
            'image.uploaded' => 'Снимката не се качи.',
            'image.image' => 'Файлът трябва да е снимка.',
            'image.mimes' => 'Файлът трябва да е снимка.',
            'image.max' => 'Снимката трябва да е до 5 MB.',
            'image.dimensions' => 'Снимката е твърде голяма.',
        ]);

        $message = trim($data['message']);

        if ($message === '') {
            throw ValidationException::withMessages([
                'message' => 'Напиши кратко съобщение.',
            ]);
        }

        if (Setting::flagsOffensive($message)) {
            throw ValidationException::withMessages([
                'message' => 'Съобщението съдържа забранена дума.',
            ]);
        }

        if (Pin::hasActivePinNearby($deviceHash, (float) $data['latitude'], (float) $data['longitude'])) {
            throw ValidationException::withMessages([
                'spot' => 'Вече имаш пин на това място.',
            ]);
        }

        $kind = $data['kind'] ?? Pin::KIND_NORMAL;
        $startsAt = $kind === Pin::KIND_UPCOMING
            ? Pin::parseStartsAt($data['starts_at'] ?? null)
            : null;
        // Checked before the photo is saved, so a wrong date does not leave a photo behind.
        $schedule = Pin::locatedSchedule($kind, $startsAt, $data['duration']);
        $path = null;

        if ($request->hasFile('image')) {
            try {
                $path = PinPhoto::storeUpload($request->file('image'));
            } catch (RuntimeException) {
                throw ValidationException::withMessages([
                    'image' => 'Снимката не се качи.',
                ]);
            }
        }

        $pin = Pin::query()->create([
            'device_hash' => $deviceHash,
            'message' => $message,
            'category' => $data['category'] ?? null,
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'image_path' => $path,
            ...$schedule,
        ]);

        // Discord is told after the answer is sent. A slow Discord must not hold up the person posting.
        defer(fn () => app(CityNotifier::class)->announcePin($pin));

        return response()->json($pin->toApi(true), 201);
    }

    public function destroy(Request $request, Pin $pin): JsonResponse
    {
        if (! hash_equals($pin->device_hash, $this->deviceHash($request))) {
            abort(404);
        }

        $pin->deleteImage();
        $pin->delete();

        return response()->json(['deleted' => true]);
    }

    public function replies(Request $request, Pin $pin): JsonResponse
    {
        $this->ensureActive($pin);
        if ($this->hiddenFrom($this->optionalDeviceHash($request), $pin)) {
            abort(404);
        }

        if ($pin->isImported()) {
            return response()->json(['replies' => []]);
        }

        $hash = $this->optionalDeviceHash($request);
        $owner = is_string($hash) && hash_equals($pin->device_hash, $hash);
        $replies = $pin->replies()
            ->when(! $owner, function ($query) use ($hash) {
                $query->where(function ($inner) use ($hash) {
                    $inner->where('author_only', false);
                    if (is_string($hash)) {
                        $inner->orWhere('device_hash', $hash);
                    }
                });
            })
            ->when(is_string($hash), fn ($query) => $query->whereNotIn(
                'device_hash',
                DeviceBlock::query()->where('blocker_hash', $hash)->select('blocked_hash'),
            ))
            ->orderBy('id')
            ->get()
            ->map(fn (Reply $reply) => $reply->toApi(
                is_string($hash) && hash_equals($reply->device_hash, $hash)
            ))
            ->values();

        return response()->json(['replies' => $replies]);
    }

    public function storeReply(Request $request, Pin $pin): JsonResponse
    {
        $deviceHash = $this->deviceHash($request);
        $this->ensureActive($pin);

        if ($pin->isImported()) {
            throw ValidationException::withMessages([
                'reply' => 'На системен пин не се отговаря.',
            ]);
        }

        if (hash_equals($pin->device_hash, $deviceHash)) {
            throw ValidationException::withMessages([
                'reply' => 'Не можеш да отговаряш на своя пин.',
            ]);
        }

        if (Device::query()->where('device_hash', $deviceHash)->whereNotNull('banned_at')->exists()) {
            throw ValidationException::withMessages([
                'device' => 'Това устройство не може да отговаря.',
            ]);
        }

        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.Reply::MAX_LENGTH],
            'author_only' => ['sometimes', 'boolean'],
        ], [
            'message.required' => 'Напиши кратък отговор.',
            'message.max' => 'Отговорът може да е до 200 знака.',
        ]);

        $message = trim($data['message']);

        if ($message === '') {
            throw ValidationException::withMessages([
                'message' => 'Напиши кратък отговор.',
            ]);
        }

        if (Setting::flagsOffensive($message)) {
            throw ValidationException::withMessages([
                'message' => 'Отговорът съдържа забранена дума.',
            ]);
        }

        if (Reply::query()->where('pin_id', $pin->id)->where('device_hash', $deviceHash)->exists()) {
            throw ValidationException::withMessages([
                'reply' => 'Вече си отговорил на този пин.',
            ]);
        }

        try {
            $reply = Reply::query()->create([
                'pin_id' => $pin->id,
                'device_hash' => $deviceHash,
                'message' => $message,
                'author_only' => $request->boolean('author_only'),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'reply' => 'Вече си отговорил на този пин.',
            ]);
        }

        return response()->json($reply->toApi(true), 201);
    }

    public function report(Request $request, Pin $pin): JsonResponse
    {
        $deviceHash = $this->deviceHash($request);
        $this->ensureActive($pin);

        if (hash_equals($pin->device_hash, $deviceHash)) {
            throw ValidationException::withMessages([
                'report' => 'Не можеш да докладваш своя пин.',
            ]);
        }

        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(Report::PHRASES))],
        ]);

        $result = DB::transaction(function () use ($pin, $deviceHash, $data) {
            $fresh = false;
            try {
                Report::query()->create([
                    'pin_id' => $pin->id,
                    'device_hash' => $deviceHash,
                    'reason' => $data['reason'],
                ]);
                $fresh = true;
            } catch (UniqueConstraintViolationException) {
                // This device already reported the pin. The count stays the same.
            }

            if (Report::query()->where('pin_id', $pin->id)->count() < Report::DELETES_AT) {
                return ['fresh' => $fresh, 'deleted' => false];
            }

            $pin->deleteImage();
            $pin->delete();

            return ['fresh' => $fresh, 'deleted' => true];
        });

        if ($result['fresh']) {
            defer(fn () => app(ReportChannel::class)->pin($pin->id, $data['reason']));
        }

        return response()->json([
            'reported' => true,
            'deleted' => $result['deleted'],
        ]);
    }

    public function block(Request $request, Pin $pin): JsonResponse
    {
        $viewer = $this->deviceHash($request);
        $this->ensureActive($pin);

        if ($pin->isImported()) {
            throw ValidationException::withMessages([
                'block' => 'Системен пин не се блокира.',
            ]);
        }

        if (hash_equals($pin->device_hash, $viewer)) {
            throw ValidationException::withMessages([
                'block' => 'Не можеш да блокираш своето устройство.',
            ]);
        }

        try {
            DeviceBlock::query()->create([
                'blocker_hash' => $viewer,
                'blocked_hash' => $pin->device_hash,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Already blocked for this viewer.
        }

        return response()->json(['blocked' => true]);
    }

    private function orLike($query, string $column, string $value): void
    {
        $query->orWhereRaw($column.' LIKE ? ESCAPE ?', [$this->like($value), '\\']);
    }

    private function relevanceSql(int $phrases, int $terms): string
    {
        $parts = [];

        for ($index = 0; $index < $phrases; $index++) {
            $parts[] = '(CASE WHEN message = ? THEN 160 ELSE 0 END)';
            $parts[] = '(CASE WHEN message LIKE ? ESCAPE ? THEN 80 ELSE 0 END)';
            $parts[] = '(CASE WHEN description LIKE ? ESCAPE ? THEN 40 ELSE 0 END)';
        }

        for ($index = 0; $index < $terms; $index++) {
            $parts[] = '(CASE WHEN message LIKE ? ESCAPE ? THEN 8 ELSE 0 END)';
            $parts[] = '(CASE WHEN description LIKE ? ESCAPE ? THEN 3 ELSE 0 END)';
        }

        return implode(' + ', $parts);
    }

    /**
     * @param  list<string>  $phrases
     * @param  list<string>  $terms
     * @return list<string>
     */
    private function relevanceBindings(array $phrases, array $terms): array
    {
        $bindings = [];

        foreach ($phrases as $phrase) {
            $bindings[] = $phrase;
            $bindings[] = $this->like($phrase);
            $bindings[] = '\\';
            $bindings[] = $this->like($phrase);
            $bindings[] = '\\';
        }

        foreach ($terms as $term) {
            $bindings[] = $this->like($term);
            $bindings[] = '\\';
            $bindings[] = $this->like($term);
            $bindings[] = '\\';
        }

        return $bindings;
    }

    private function like(string $value): string
    {
        return '%'.addcslashes($value, '%_\\').'%';
    }

    private function deviceHash(Request $request): string
    {
        $id = $request->header('X-Device-Id');

        if (! is_string($id) || ! Str::isUuid($id)) {
            throw ValidationException::withMessages([
                'device' => 'Нужен е идентификатор на устройството.',
            ]);
        }

        return hash('sha256', $id);
    }

    private function ensureActive(Pin $pin): void
    {
        if (! $pin->isPublic()) {
            abort(404);
        }
    }

    private function hiddenFrom(?string $viewer, Pin $pin): bool
    {
        if ($viewer === null) {
            return false;
        }

        return DeviceBlock::query()
            ->where('blocker_hash', $viewer)
            ->where('blocked_hash', $pin->device_hash)
            ->exists();
    }

    private function optionalDeviceHash(Request $request): ?string
    {
        $id = $request->header('X-Device-Id');

        if (! is_string($id) || ! Str::isUuid($id)) {
            return null;
        }

        return hash('sha256', $id);
    }
}
