<?php

namespace App\Http\Controllers;

use App\Models\Pin;
use App\Models\Reply;
use App\Support\LinkPreview;
use App\Support\PinPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PinPageController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->render($request, null, null);
    }

    public function city(Request $request, string $city): Response
    {
        return $this->render($request, $city, null);
    }

    public function show(Request $request, string $city, string $pin): Response|RedirectResponse
    {
        $id = self::idFromToken($pin);
        $found = $id === null ? null : Pin::query()->find($id);

        $cities = PinPage::directory();

        // The page of an event that is over shows what comes next in the city, not a dead end.
        if ($found === null || ! $found->isPublic() || $found->suppressed_at !== null) {
            abort_if($id === null || PinPage::cityBySlug($cities, $city) === null, 404);

            return $this->render($request, $city, null, $cities, true)->setStatusCode(404);
        }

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

    /**
     * @param  list<array{name: string, slug: string, latitude: float, longitude: float, find: string}>|null  $cities
     */
    private function render(Request $request, ?string $citySlug, ?Pin $pin, ?array $cities = null, bool $ended = false): Response
    {
        $cities ??= PinPage::directory();
        $city = null;

        if ($citySlug !== null) {
            $city = PinPage::cityBySlug($cities, $citySlug);

            if ($city === null) {
                abort(404);
            }
        }

        $pins = $city === null ? [] : PinPage::pinsInCity($city, $cities);
        $cards = PinPage::cards($pins);
        $replies = $pin === null
            ? collect()
            : Reply::query()->where('pin_id', $pin->id)->where('author_only', false)->oldest()->get();
        $root = rtrim($request->getSchemeAndHttpHost(), '/');

        if ($pin !== null && $city !== null) {
            $url = $root.PinPage::path($pin, $cities);
            $description = trim((string) $pin->description);
            $preview = LinkPreview::page(
                $pin->message.($pin->starts_at !== null ? ', '.$pin->starts_at->copy()->timezone('Europe/Sofia')->locale('bg')->translatedFormat('j F') : '').' — '.$city['name'],
                $description !== '' ? $description : $pin->message.' в '.$city['name'].'. '.PinPage::dateLabel($pin).'. Виж мястото на картата в Kostaa.',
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
                'Събития в '.$city['name'].' днес и тази седмица — Kostaa',
                'Какво се случва в '.$city['name'].': '.($cards !== [] ? count($cards).' '.(count($cards) === 1 ? 'събитие' : 'събития').' — ' : '').'концерти, театър, спорт и изложби, подредени по ден, с час и място на картата.',
                $root.'/pins/'.$city['slug'],
            );
            $jsonLd = $ended || $pins === [] ? null : PinPage::listJsonLd($pins, $city, $root);
        } else {
            $preview = LinkPreview::page(
                'Събития в България по градове — Kostaa',
                'Концерти, театър, спорт и изложби в София, Пловдив, Варна, Бургас, Стара Загора и още градове. Избери град и виж какво предстои.',
                $root.'/pins',
            );
            $jsonLd = null;
        }

        $noindex = $ended || ($pin !== null && $pin->isAnonymous());
        $response = response()->view($pin !== null ? 'pins.show' : ($city !== null ? 'pins.city' : 'pins.index'), [
            'phoneBar' => ['active' => $city === null ? 'cities' : 'list', 'citySlug' => $city['slug'] ?? null],
            'noindex' => $noindex,
            'preview' => $preview,
            'cities' => PinPage::withCounts($cities),
            'city' => $city,
            'pins' => $pins,
            'cards' => $cards,
            'soon' => $city === null ? PinPage::soonest($cities, 12) : [],
            'pin' => $pin,
            'ended' => $ended,
            'replies' => $replies,
            'jsonLd' => $jsonLd,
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
