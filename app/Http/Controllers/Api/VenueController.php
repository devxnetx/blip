<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Venue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class VenueController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $bounds = $request->validate([
            'north' => ['required', 'numeric', 'between:-90,90'],
            'south' => ['required', 'numeric', 'between:-90,90'],
            'east' => ['required', 'numeric', 'between:-180,180'],
            'west' => ['required', 'numeric', 'between:-180,180'],
        ]);

        if ($bounds['north'] < $bounds['south'] || $bounds['east'] < $bounds['west']) {
            throw ValidationException::withMessages([
                'bounds' => 'Границите на картата са невалидни.',
            ]);
        }

        $venues = Venue::query()
            ->select(['id', 'name', 'latitude', 'longitude', 'categories', 'photos', 'hours', 'operational_status'])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereBetween('latitude', [$bounds['south'], $bounds['north']])
            ->whereBetween('longitude', [$bounds['west'], $bounds['east']])
            ->orderBy('name')
            ->limit(5000)
            ->get()
            ->reject(fn (Venue $venue) => $venue->closedForever())
            ->map(fn (Venue $venue) => $venue->toMapPoint())
            ->values();

        return response()->json(['venues' => $venues])
            ->header('Cache-Control', 'public, max-age=60');
    }

    public function show(Venue $venue): JsonResponse
    {
        if ($venue->closedForever()) {
            abort(404);
        }

        return response()->json(['venue' => $venue->toMapDetail()])
            ->header('Cache-Control', 'public, max-age=60');
    }
}
