<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Pin;
use App\Models\Reply;
use App\Support\LinkPreview;
use App\Support\Phone;
use App\Support\PinPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PinPageController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->phoneRedirect($request)) {
            return $redirect;
        }

        return $this->render($request, null, null);
    }

    public function city(Request $request, string $city): Response|RedirectResponse
    {
        if ($redirect = $this->phoneRedirect($request, $city)) {
            return $redirect;
        }

        return $this->render($request, $city, null);
    }

    public function show(Request $request, string $city, string $pin): Response|RedirectResponse
    {
        $id = self::idFromToken($pin);
        $found = $id === null ? null : Pin::query()->find($id);

        if ($found === null || ! $found->isPublic() || $found->suppressed_at !== null) {
            abort(404);
        }

        $cities = PinPage::directory();
        $path = PinPage::path($found, $cities);

        if ($path === null) {
            abort(404);
        }

        $current = '/'.$request->path();

        if ($current !== $path) {
            $query = $request->getQueryString();

            return redirect($path.($query ? '?'.$query : ''), 301);
        }

        return $this->render($request, $city, $found, $cities);
    }

    public function sitemap(Request $request): Response
    {
        $root = rtrim($request->getSchemeAndHttpHost(), '/');
        $urls = [];

        foreach (PinPage::guide() as $group) {
            foreach ($group['links'] as $link) {
                if (! str_starts_with($link['path'], '/')) {
                    continue;
                }

                $urls[$root.$link['path']] = ['loc' => $root.$link['path'], 'lastmod' => null];
            }
        }

        foreach (PinPage::sitemapUrls($root) as $row) {
            $urls[$row['loc']] = $row;
        }

        return response()
            ->view('sitemap', ['urls' => array_values($urls)])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(Request $request): Response
    {
        $root = rtrim($request->getSchemeAndHttpHost(), '/');
        $body = "User-agent: *\nAllow: /\n\nSitemap: {$root}/sitemap.xml\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function phoneRedirect(Request $request, ?string $city = null): ?RedirectResponse
    {
        // The map links here with ?list=1 when the browser cannot draw it.
        if ($request->boolean('list') || ! Phone::is($request->userAgent())) {
            return null;
        }

        // The map opens on the city the visitor asked for.
        $known = $city !== null && PinPage::cityBySlug(PinPage::directory(), $city) !== null;

        return redirect()->route('map', $known ? ['city' => $city] : []);
    }

    /**
     * @param  list<array{name: string, slug: string, latitude: float, longitude: float, find: string}>|null  $cities
     */
    private function render(Request $request, ?string $citySlug, ?Pin $pin, ?array $cities = null): Response
    {
        $cities ??= PinPage::directory();
        $city = null;

        if ($citySlug !== null) {
            $city = PinPage::cityBySlug($cities, $citySlug);

            if ($city === null) {
                abort(404);
            }
        }

        $category = $request->query('category');
        $listed = Category::listedOptions();
        $category = is_string($category) && array_key_exists($category, $listed) ? $category : null;
        $km = (int) $request->query('km', 18);
        $km = max(1, min(30, $km));

        $pins = $city === null ? [] : PinPage::pinsInCity($city, $category, $km, $cities, $pin?->id);
        $replies = $pin === null
            ? collect()
            : Reply::query()->where('pin_id', $pin->id)->where('author_only', false)->oldest()->get();

        $root = rtrim($request->getSchemeAndHttpHost(), '/');
        $map = [
            'latitude' => $pin?->latitude ?? $city['latitude'] ?? 42.4258,
            'longitude' => $pin?->longitude ?? $city['longitude'] ?? 25.6345,
            'zoom' => $pin !== null ? 17 : 12,
            'marked' => $pin !== null,
        ];

        if ($pin !== null && $city !== null) {
            $url = $root.PinPage::path($pin, $cities);
            $description = trim((string) $pin->description);
            $preview = LinkPreview::page(
                $pin->message.' — '.$city['name'].' — Kostaa',
                $description !== '' ? $description : LinkPreview::FALLBACK_DESCRIPTION,
                $url,
            );
            $image = $pin->imageUrl();
            if ($image !== null) {
                $preview['image'] = $image;
                $path = strtolower((string) parse_url($image, PHP_URL_PATH));
                $preview['image_type'] = match (true) {
                    str_ends_with($path, '.png') => 'image/png',
                    str_ends_with($path, '.webp') => 'image/webp',
                    str_ends_with($path, '.gif') => 'image/gif',
                    default => 'image/jpeg',
                };
            }
            $jsonLd = $pin->isAnonymous() ? null : PinPage::jsonLd($pin, $city, $url);
        } elseif ($city !== null) {
            $preview = LinkPreview::page(
                'Пинове в '.$city['name'].' — Kostaa',
                'Какво се случва в '.$city['name'].' в момента.',
                $root.'/pins/'.$city['slug'],
            );
            $jsonLd = null;
        } else {
            $preview = LinkPreview::page(
                'Пинове — Kostaa',
                'Пинове по градове. Избери град и отвори бележка или събитие.',
                $root.'/pins',
            );
            $jsonLd = null;
        }

        $noindex = $pin !== null && $pin->isAnonymous();
        $response = response()->view('pins', [
            'wide' => true,
            'noindex' => $noindex,
            'preview' => $preview,
            'cities' => PinPage::withCounts($cities),
            'city' => $city,
            'pins' => $pins,
            'pin' => $pin,
            'replies' => $replies,
            'listed' => $listed,
            'category' => $category,
            'km' => $km,
            'map' => $map,
            'jsonLd' => $jsonLd,
            'query' => array_filter([
                'km' => (string) $km,
                'category' => $category,
                'list' => $request->boolean('list') ? '1' : null,
            ], fn (?string $value): bool => $value !== null && $value !== ''),
        ]);

        if ($noindex) {
            $response->header('X-Robots-Tag', 'noindex');
        }

        return $response;
    }

    private static function idFromToken(string $token): ?int
    {
        if (preg_match('/-(\d+)$/', $token, $match) !== 1) {
            return null;
        }

        return (int) $match[1];
    }
}
