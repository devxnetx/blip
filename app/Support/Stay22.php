<?php

namespace App\Support;

use App\Models\Pin;
use Illuminate\Support\Carbon;

class Stay22
{
    /**
     * Stay map for one placed event. Null when the pin is not an outing or has no point.
     */
    public static function embedUrl(Pin $pin): ?string
    {
        $aid = config('blip.stay22_aid');

        if (! is_string($aid) || $aid === '' || ! self::outing($pin) || $pin->latitude === null || $pin->longitude === null) {
            return null;
        }

        $query = [
            'aid' => $aid,
            'lat' => $pin->latitude,
            'lng' => $pin->longitude,
            // Street-level zoom hides the city's hotels and the booking list stays closed.
            'zoom' => 13,
            'viewmode' => 'all',
            'listviewexpand' => 'true',
            'campaign' => 'pin-'.$pin->id,
            'maincolor' => 'c2410c',
        ];

        $stay = self::dates($pin);

        if ($stay !== null) {
            $query['checkin'] = $stay['checkin'];
            $query['checkout'] = $stay['checkout'];
        }

        return 'https://www.stay22.com/embed/gm?'.http_build_query($query);
    }

    private static function outing(Pin $pin): bool
    {
        return in_array($pin->category, ['event', 'sport', 'art'], true);
    }

    /**
     * @return array{checkin: string, checkout: string}|null
     */
    private static function dates(Pin $pin): ?array
    {
        $now = Carbon::now('Europe/Sofia');

        if ($pin->expires_at !== null && $pin->expires_at->copy()->timezone('Europe/Sofia')->lessThan($now)) {
            return null;
        }

        $today = $now->copy()->startOfDay();
        $start = $pin->starts_at?->copy()->timezone('Europe/Sofia')->startOfDay() ?? $today->copy();
        $checkin = $start->greaterThan($today) ? $start : $today->copy();
        $lastDay = $pin->expires_at?->copy()->timezone('Europe/Sofia')->startOfDay();
        $checkout = $lastDay !== null && $lastDay->greaterThan($checkin)
            ? $lastDay->copy()->addDay()
            : $checkin->copy()->addDay();

        return [
            'checkin' => $checkin->toDateString(),
            'checkout' => $checkout->toDateString(),
        ];
    }
}
