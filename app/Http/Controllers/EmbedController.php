<?php

namespace App\Http\Controllers;

use App\Support\EmbedException;
use App\Support\EmbedFeed;
use App\Support\EmbedUrl;
use App\Support\LinkPreview;
use App\Support\MapCities;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class EmbedController extends Controller
{
    public function docs(): View
    {
        return view('embeds', [
            'preview' => LinkPreview::page(
                'Embeds — Kostaa',
                'Вгради сивата карта на Kostaa. Подаваш JSON, ние показваме точките.',
                url('/embeds'),
            ),
            'example' => [
                'version' => 1,
                'items' => [[
                    'id' => '52',
                    'title' => 'Полет с балон',
                    'latitude' => 42.15,
                    'longitude' => 24.75,
                    'image' => 'https://example.com/photo.jpg',
                    'summary' => 'Кратко описание',
                    'price' => '149.00 €',
                    'call_to_action' => [
                        'label' => 'Купи',
                        'url' => 'https://example.com/product',
                    ],
                ]],
            ],
        ]);
    }

    public function show(Request $request, string $mode = 'pins'): View|Response|RedirectResponse
    {
        return $this->map($request, $mode);
    }

    public function partner(string $partner, string $mode = 'clusters'): View
    {
        $found = EmbedFeed::partner($partner);
        abort_if($found === null, 404);

        return view('embed', [
            'title' => $found['name'].' — Kostaa',
            'itemsUrl' => route('embed.partner.items', ['partner' => $partner]),
            'error' => null,
            'mode' => $mode === 'clusters' ? 'clusters' : 'pins',
        ]);
    }

    public function legacy(Request $request): RedirectResponse
    {
        $data = $request->query('data');
        if (! is_string($data) || trim($data) === '') {
            return redirect()->route('embeds');
        }

        return redirect()->route('embed.pins', ['data' => $data]);
    }

    public function legacyPartner(string $partner): RedirectResponse
    {
        abort_if(EmbedFeed::partner($partner) === null, 404);

        return redirect()->route('embed.clusters.partner', ['partner' => $partner]);
    }

    public function items(Request $request): JsonResponse
    {
        $data = $request->query('data');
        if (! is_string($data) || trim($data) === '') {
            return response()->json(['message' => 'Липсва адрес към JSON.'], 422);
        }

        return $this->json($request, fn (): array => EmbedFeed::forUrl($data));
    }

    public function partnerItems(Request $request, string $partner): JsonResponse
    {
        if (EmbedFeed::partner($partner) === null) {
            abort(404);
        }

        return $this->json($request, fn (): array => EmbedFeed::forPartner($partner));
    }

    private function map(Request $request, string $mode): View|Response|RedirectResponse
    {
        $data = $request->query('data');
        if (! is_string($data) || trim($data) === '') {
            return redirect()->route('embeds');
        }

        try {
            EmbedUrl::publicHttps($data);
        } catch (EmbedException $exception) {
            return response()->view('embed', [
                'title' => 'Embed — Kostaa',
                'itemsUrl' => null,
                'error' => $exception->getMessage(),
                'mode' => $mode === 'clusters' ? 'clusters' : 'pins',
            ], 422);
        }

        return view('embed', [
            'title' => 'Embed — Kostaa',
            'itemsUrl' => route('embed.items', ['data' => $data]),
            'error' => null,
            'mode' => $mode === 'clusters' ? 'clusters' : 'pins',
        ]);
    }

    /**
     * @param  callable(): list<array<string, mixed>>  $load
     */
    private function json(Request $request, callable $load): JsonResponse
    {
        set_time_limit(90);

        try {
            $items = $load();
        } catch (EmbedException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $payload = ['items' => $this->within($items, $request)];
        if ($this->bounded($request)) {
            $payload['cities'] = $this->cityCounts($items);
        }

        return response()->json($payload)->header('Cache-Control', 'public, max-age=60');
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function within(array $items, Request $request): array
    {
        if (! $this->bounded($request)) {
            return $items;
        }

        $north = (float) $request->query('north');
        $south = (float) $request->query('south');
        $east = (float) $request->query('east');
        $west = (float) $request->query('west');
        if ($north < $south || $east < $west) {
            return [];
        }

        return array_values(array_filter(
            $items,
            fn (array $item): bool => (float) $item['latitude'] <= $north
                && (float) $item['latitude'] >= $south
                && (float) $item['longitude'] <= $east
                && (float) $item['longitude'] >= $west,
        ));
    }

    private function bounded(Request $request): bool
    {
        foreach (['north', 'south', 'east', 'west'] as $key) {
            if (! is_numeric($request->query($key))) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{name: string, count: int}>
     */
    private function cityCounts(array $items): array
    {
        $cities = MapCities::all();
        $counts = array_fill_keys(array_column($cities, 'name'), 0);

        foreach ($items as $item) {
            $nearest = null;
            $nearestMeters = (float) MapCities::RADIUS_METERS;
            foreach ($cities as $city) {
                $meters = $this->meters(
                    (float) $item['latitude'],
                    (float) $item['longitude'],
                    $city['latitude'],
                    $city['longitude'],
                );
                if ($meters < $nearestMeters) {
                    $nearestMeters = $meters;
                    $nearest = $city['name'];
                }
            }
            if ($nearest !== null) {
                $counts[$nearest]++;
            }
        }

        return array_map(
            fn (array $city): array => ['name' => $city['name'], 'count' => $counts[$city['name']]],
            $cities,
        );
    }

    private function meters(float $fromLat, float $fromLng, float $toLat, float $toLng): float
    {
        $lat = deg2rad($toLat - $fromLat);
        $lng = deg2rad($toLng - $fromLng);
        $haversine = sin($lat / 2) ** 2
            + cos(deg2rad($fromLat)) * cos(deg2rad($toLat)) * sin($lng / 2) ** 2;

        return 2 * 6371000 * asin(min(1, sqrt($haversine)));
    }
}
