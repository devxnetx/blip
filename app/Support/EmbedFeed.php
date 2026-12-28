<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

class EmbedFeed
{
    public const MAX_BYTES = 8_000_000;

    public const MAX_ITEMS = 5000;

    public const TTL_SECONDS = 600;

    /**
     * @return array<string, array{name: string, source: string, transformer: string}>
     */
    public static function partners(): array
    {
        return [
            'makaroon' => [
                'name' => 'Makaroon',
                'source' => 'https://makaroon.bg/admin/google-map.kzl.php?langid=2',
                'transformer' => 'makaroon',
            ],
        ];
    }

    /**
     * @return array{name: string, source: string, transformer: string}|null
     */
    public static function partner(string $slug): ?array
    {
        return self::partners()[$slug] ?? null;
    }

    /**
     * @return list<array{id: string, title: string, latitude: float, longitude: float, image: ?string, summary: string, price: ?string, category: string, starts_at: ?string, ends_at: ?string, call_to_action: ?array{label: string, url: string}}>
     */
    public static function forPartner(string $slug): array
    {
        $partner = self::partner($slug);
        if ($partner === null) {
            throw new EmbedException('Няма такъв партньор.');
        }

        return self::cached('embed:2:partner:'.$slug, fn (): array => self::pull($partner['source'], $partner['transformer']));
    }

    /**
     * @return list<array{id: string, title: string, latitude: float, longitude: float, image: ?string, summary: string, price: ?string, category: string, starts_at: ?string, ends_at: ?string, call_to_action: ?array{label: string, url: string}}>
     */
    public static function forUrl(string $url): array
    {
        $url = EmbedUrl::publicHttps($url);

        return self::cached('embed:2:url:'.hash('sha256', $url), fn (): array => self::pull($url, 'standard'));
    }

    /**
     * The list with the address of the small copy of each photo, where there is one.
     * embeds:make-thumbs makes them in the background, so a visitor never waits for it.
     *
     * @return list<array<string, mixed>>
     */
    public static function withThumbs(string $slug): array
    {
        $ready = array_flip(Storage::disk('public')->files('embed-thumbs/'.$slug));

        return array_map(function (array $item) use ($ready, $slug): array {
            $key = $item['image'] === null ? null : self::thumbKey($slug, $item['image']);

            return [...$item, 'thumb' => $key !== null && isset($ready[$key]) ? url('/storage/'.$key).'?v=1' : null];
        }, self::forPartner($slug));
    }

    /**
     * Makes the small copies that are missing and drops the ones that are no longer in the list.
     *
     * @return array{made: int, failed: int, left: int, deleted: int}
     */
    public static function makeThumbs(string $slug, int $seconds): array
    {
        $disk = Storage::disk('public');
        $have = $disk->files('embed-thumbs/'.$slug);
        $want = [];

        foreach (self::forPartner($slug) as $item) {
            if ($item['image'] !== null) {
                $want[self::thumbKey($slug, $item['image'])] = $item['image'];
            }
        }

        $until = microtime(true) + $seconds;
        $missing = array_diff_key($want, array_flip($have));
        $made = 0;
        $failed = 0;

        foreach ($missing as $key => $url) {
            if (microtime(true) > $until) {
                break;
            }

            try {
                $small = PinPhoto::square(self::fetch($url, 12_000_000, 10, 'image/*'));
            } catch (EmbedException) {
                $small = null;
            }

            if ($small === null) {
                $failed++;

                continue;
            }

            $disk->put($key, $small);
            $made++;
        }

        $old = array_values(array_diff($have, array_keys($want)));
        $disk->delete($old);

        return ['made' => $made, 'failed' => $failed, 'left' => count($missing) - $made - $failed, 'deleted' => count($old)];
    }

    private static function thumbKey(string $slug, string $image): string
    {
        return 'embed-thumbs/'.$slug.'/'.substr(hash('sha256', $image), 0, 32).'.webp';
    }

    /**
     * @param  callable(): list<array<string, mixed>>  $load
     * @return list<array<string, mixed>>
     */
    private static function cached(string $key, callable $load): array
    {
        $hit = Cache::get($key);
        if (is_array($hit)) {
            return $hit;
        }

        $items = $load();
        Cache::put($key, $items, self::TTL_SECONDS);

        return $items;
    }

    /** Reads a public https address. The host is looked up once and the answer is used, so it cannot change in between. */
    private static function fetch(string $url, int $limit, int $seconds, string $accept): string
    {
        $target = EmbedUrl::resolve($url);
        $url = $target['url'];
        $ip = str_contains($target['ip'], ':') ? '['.$target['ip'].']' : $target['ip'];

        try {
            $response = Http::withOptions([
                'allow_redirects' => false,
                'curl' => [CURLOPT_RESOLVE => [$target['host'].':443:'.$ip]],
                'timeout' => $seconds,
                'connect_timeout' => 8,
                'on_headers' => function ($incoming) use ($limit): void {
                    $length = $incoming->getHeaderLine('Content-Length');
                    if ($length !== '' && (int) $length > $limit) {
                        throw new EmbedException('Файлът е твърде голям.');
                    }
                },
            ])->withHeaders([
                'Accept' => $accept,
                'User-Agent' => 'KostaaEmbed/1.0 (+https://kostaa.bg/embeds)',
            ])->get($url);
        } catch (EmbedException $exception) {
            throw $exception;
        } catch (ConnectionException) {
            throw new EmbedException('Адресът не се отваря.');
        } catch (Throwable $exception) {
            $previous = $exception->getPrevious();
            if ($previous instanceof EmbedException) {
                throw $previous;
            }
            throw new EmbedException('Адресът не се отваря.');
        }

        if ($response->redirect()) {
            throw new EmbedException('Адресът не трябва да пренасочва.');
        }

        if (! $response->successful()) {
            throw new EmbedException('Адресът не върна данни.');
        }

        $body = $response->body();
        if (strlen($body) > $limit) {
            throw new EmbedException('Файлът е твърде голям.');
        }

        return $body;
    }

    /**
     * @return list<array{id: string, title: string, latitude: float, longitude: float, image: ?string, summary: string, price: ?string, category: string, starts_at: ?string, ends_at: ?string, call_to_action: ?array{label: string, url: string}}>
     */
    public static function pull(string $url, string $transformer): array
    {
        $payload = json_decode(self::fetch($url, self::MAX_BYTES, 20, 'application/json, text/plain, */*'), true);
        if (! is_array($payload)) {
            throw new EmbedException('Файлът не е JSON.');
        }

        $items = $transformer === 'makaroon'
            ? self::makaroon($payload)
            : self::standard($payload);

        return array_slice($items, 0, self::MAX_ITEMS);
    }

    /**
     * @return list<array{id: string, title: string, latitude: float, longitude: float, image: ?string, summary: string, price: ?string, category: string, starts_at: ?string, ends_at: ?string, call_to_action: ?array{label: string, url: string}}>
     */
    public static function standard(array $payload): array
    {
        if (array_key_exists('version', $payload) && (! is_scalar($payload['version']) || (int) $payload['version'] !== 1)) {
            throw new EmbedException('Този JSON е от друга версия.');
        }

        $rows = array_is_list($payload) ? $payload : ($payload['items'] ?? null);
        if (! is_array($rows)) {
            throw new EmbedException('JSON трябва да има списък items.');
        }

        $items = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $item = self::standardRow($row);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{id: string, title: string, latitude: float, longitude: float, image: ?string, summary: string, price: ?string, category: string, starts_at: ?string, ends_at: ?string, call_to_action: ?array{label: string, url: string}}|null
     */
    private static function standardRow(array $row): ?array
    {
        $id = self::text($row['id'] ?? '');
        $title = self::plain($row['title'] ?? '', 180);
        if ($id === '' || $title === '' || strlen($id) > 80) {
            return null;
        }

        $latitude = self::coordinate($row['latitude'] ?? null, -90, 90);
        $longitude = self::coordinate($row['longitude'] ?? null, -180, 180);
        if ($latitude === null || $longitude === null) {
            return null;
        }

        $action = $row['call_to_action'] ?? null;
        $link = null;
        if (is_array($action)) {
            $url = self::https($action['url'] ?? null);
            if ($url !== null) {
                $label = self::plain($action['label'] ?? '', 40);
                $link = ['label' => $label !== '' ? $label : 'Отвори', 'url' => $url];
            }
        }

        $price = $row['price'] ?? null;
        if (is_int($price) || is_float($price)) {
            $price = (string) $price;
        }
        $price = is_string($price) ? self::plain($price, 40) : '';

        return [
            'id' => $id,
            'title' => $title,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'image' => self::https($row['image'] ?? null),
            'summary' => self::plain($row['summary'] ?? '', 400),
            'price' => $price !== '' ? $price : null,
            'category' => self::plain($row['category'] ?? '', 40),
            'starts_at' => self::moment($row['starts_at'] ?? null),
            'ends_at' => self::moment($row['ends_at'] ?? null),
            'call_to_action' => $link,
        ];
    }

    /**
     * @return list<array{id: string, title: string, latitude: float, longitude: float, image: ?string, summary: string, price: ?string, category: string, starts_at: ?string, ends_at: ?string, call_to_action: ?array{label: string, url: string}}>
     */
    public static function makaroon(array $payload): array
    {
        $rows = array_is_list($payload) ? $payload : [];
        $items = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = self::text($row['product_id'] ?? '');
            $title = self::plain($row['name'] ?? '', 180);
            $latitude = self::coordinate($row['latitude'] ?? null, -90, 90);
            $longitude = self::coordinate($row['longitude'] ?? null, -180, 180);
            if ($id === '' || $title === '' || $latitude === null || $longitude === null) {
                continue;
            }

            $path = self::text($row['seo_url'] ?? '');
            $url = null;
            if ($path !== '') {
                $url = str_starts_with($path, 'https://')
                    ? self::https($path)
                    : self::https('https://makaroon.bg/'.ltrim($path, '/'));
            }

            $price = $row['price'] ?? null;
            $shown = null;
            if (is_numeric($price)) {
                $shown = number_format((float) $price, 2, '.', '').' €';
            }

            $items[] = [
                'id' => $id,
                'title' => $title,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'image' => self::https($row['image'] ?? null),
                'summary' => self::plain($row['meta_description'] ?? '', 400),
                'price' => $shown,
                'category' => '',
                'starts_at' => null,
                'ends_at' => null,
                'call_to_action' => $url === null ? null : ['label' => 'Купи', 'url' => $url],
            ];
        }

        return $items;
    }

    /** The JSON is written by someone else. A list where a text belongs counts as empty. */
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** An ISO time. One without a zone is read as Sofia time. */
    private static function moment(mixed $value): ?string
    {
        $text = self::text($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $text) !== 1) {
            return null;
        }

        try {
            return Carbon::parse($text, 'Europe/Sofia')->utc()->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }

    private static function plain(mixed $value, int $limit): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(self::text($value)), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
        if ($text === '') {
            return '';
        }

        return mb_substr($text, 0, $limit);
    }

    private static function coordinate(mixed $value, float $min, float $max): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }
        $number = (float) $value;

        return $number >= $min && $number <= $max ? $number : null;
    }

    private static function https(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $url = trim($value);
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user'])) {
            return null;
        }

        return $url;
    }
}
