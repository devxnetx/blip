<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\PartnerEvents;
use App\Support\PinPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PartnerController extends Controller
{
    public function cities(): JsonResponse
    {
        return response()->json(['cities' => PartnerEvents::cities()]);
    }

    public function types(): JsonResponse
    {
        return response()->json(['types' => PartnerEvents::types()]);
    }

    public function times(): JsonResponse
    {
        return response()->json(['times' => PartnerEvents::times()]);
    }

    public function event(int $event): JsonResponse
    {
        $found = PartnerEvents::find($event);

        return $found === null
            ? response()->json(['message' => 'This event is over or does not exist.'], 404)
            : response()->json(['data' => $found]);
    }

    public function events(Request $request): JsonResponse
    {
        $data = $request->validate([
            'city' => ['nullable', 'string', 'max:80'],
            'type' => ['nullable', 'string', 'max:40'],
            'time' => ['nullable', 'string', Rule::in(array_keys(PartnerEvents::TIMES))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'q' => ['nullable', 'string', 'max:80'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'radius' => ['nullable', 'numeric', 'between:0.1,100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $city = $data['city'] ?? null;
        $type = $data['type'] ?? null;

        if ($city !== null && PinPage::cityBySlug(PinPage::directory(), $city) === null) {
            throw ValidationException::withMessages([
                'city' => 'Unknown city. Use a slug from /api/v1/cities.',
            ]);
        }

        if ($type !== null && ! array_key_exists($type, Category::options())) {
            throw ValidationException::withMessages([
                'type' => 'Unknown type. Use a slug from /api/v1/types.',
            ]);
        }

        return response()->json(PartnerEvents::events([
            'city' => $city,
            'type' => $type,
            'time' => $data['time'] ?? 'all',
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
            'q' => $data['q'] ?? null,
            'latitude' => isset($data['latitude']) ? (float) $data['latitude'] : null,
            'longitude' => isset($data['longitude']) ? (float) $data['longitude'] : null,
            'radius' => isset($data['radius']) ? (float) $data['radius'] : null,
            'page' => (int) ($data['page'] ?? 1),
            'limit' => (int) ($data['limit'] ?? 50),
        ]));
    }
}
