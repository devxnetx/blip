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
                'Карта за твоя сайт — Kostaa',
                'Сложи картата на Kostaa в своя сайт с твоите събития и места. Даваш адрес на JSON, а картата прави останалото.',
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
                    'category' => 'sport',
                    'starts_at' => '2027-06-12T09:00:00+03:00',
                    'ends_at' => '2027-06-12T12:00:00+03:00',
                    'call_to_action' => [
                        'label' => 'Купи',
                        'url' => 'https://example.com/product',
                    ],
                ]],
            ],
        ]);
    }

    /** The map with the list at ?data=. Without an address it explains itself. */
    public function show(Request $request): Response|RedirectResponse
    {
        $data = $request->query('data');
        if (! is_string($data) || trim($data) === '') {
            return redirect()->route('embeds');
        }

        try {
            EmbedUrl::publicHttps($data);
        } catch (EmbedException $exception) {
            return response()->view('embed-error', ['message' => $exception->getMessage()], 422);
        }

        return $this->map('Карта — Kostaa', route('embed.items', ['data' => $data]));
    }

    public function partner(string $partner): Response
    {
        $found = EmbedFeed::partner($partner);
        abort_if($found === null, 404);

        return $this->map($found['name'].' — Kostaa', route('embed.partner.items', ['partner' => $partner]));
    }

    /** There were two kinds of maps. Their addresses are already in other sites, so they lead to the one that stayed. */
    public function old(Request $request, string $kind, ?string $partner = null): RedirectResponse
    {
        return redirect()->to(
            ($partner === null ? route('embed') : route('embed.partner', ['partner' => $partner]))
                .($request->getQueryString() ? '?'.$request->getQueryString() : ''),
            301,
        );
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

        return $this->json($request, fn (): array => array_map(fn (array $item): array => [
            ...$item,
            // The name of the photo is in the address, so a new photo is asked for again.
            'thumb' => $item['image'] === null ? null : route('embed.partner.thumb', [
                'partner' => $partner,
                'id' => $item['id'],
                'v' => substr(hash('sha256', $item['image']), 0, 8),
            ]),
        ], EmbedFeed::forPartner($partner)));
    }

    public function thumb(string $partner, string $id): Response|RedirectResponse
    {
        abort_if(EmbedFeed::partner($partner) === null, 404);

        try {
            $small = EmbedFeed::thumb($partner, $id);
        } catch (EmbedException) {
            $small = null;
        }

        abort_if($small === null, 404);

        return response($small, 200, [
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    private function map(string $title, string $items): Response
    {
        return response()->view('map', [
            'preview' => LinkPreview::page($title, LinkPreview::FALLBACK_DESCRIPTION, url()->current()),
            'noindex' => true,
            'feed' => ['items' => $items],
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
