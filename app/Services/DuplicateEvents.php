<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Pin;
use App\Support\PinPage;
use Illuminate\Support\Collection;

/**
 * Imported events that share a map city, a name, and a start minute.
 * One pin stays. The others are hidden so the next import leaves them alone.
 */
class DuplicateEvents
{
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
            ->get();

        $devices = Device::query()
            ->whereIn('device_hash', $pins->pluck('device_hash')->unique()->filter()->all())
            ->get()
            ->keyBy('device_hash');

        $groups = [];

        foreach ($pins as $pin) {
            $key = self::key($pin);

            if ($key === null) {
                continue;
            }

            $groups[$key][] = $pin;
        }

        $folded = [];

        foreach ($groups as $group) {
            if (count($group) < 2) {
                continue;
            }

            $choice = collect($group);
            $keeper = self::keeper($choice, $devices);
            $hidden = [];

            foreach ($choice as $pin) {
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

    public static function key(Pin $pin): ?string
    {
        if ($pin->starts_at === null) {
            return null;
        }

        $city = PinPage::cityFor($pin, PinPage::directory());

        if ($city === null) {
            return null;
        }

        $name = preg_replace('/\s+/u', ' ', mb_strtolower(trim($pin->message))) ?? '';

        if ($name === '') {
            return null;
        }

        return $city['name']."\n".$name."\n".$pin->starts_at->timezone('Europe/Sofia')->format('Y-m-d H:i');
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
