<?php

namespace App\Services\FacebookEvents;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Public Facebook events, read through ScrapeAtlas. A page of a city, a search, and one event cost a credit each.
 * A request that fails costs nothing.
 */
class Client
{
    private const ROOT = 'https://api.scrapeatlas.com/v1/facebook/';

    /** Facebook was busy, or ScrapeAtlas was. The same question a little later often gets its answer. */
    private const AGAIN = [429, 500, 502, 503, 504];

    private const GIVE_UP_AFTER = 6;

    public int $spent = 0;

    public ?int $left = null;

    private int $failures = 0;

    /** @var (callable(string): void)|null */
    public $log = null;

    /**
     * One page of the events that Facebook shows for a city.
     *
     * @param  array<string, mixed>  $city
     * @return array{rows: list<array<string, mixed>>, cursor: ?string}
     */
    public function city(array $city, ?string $cursor = null): array
    {
        return $this->page($this->ask('events', ['url' => (string) $city['url'], 'cursor' => $cursor]));
    }

    /**
     * Events found by words between two days. With a city, only events that Facebook puts in it.
     * The second page of a search is nearly always refused, so the importer asks for fewer days instead.
     *
     * @param  array<string, mixed>|null  $city
     * @return array{rows: list<array<string, mixed>>, cursor: ?string}
     */
    public function search(string $words, string $from, string $to, ?array $city = null): array
    {
        return $this->page($this->ask('events/search', [
            'query' => $words,
            'location_id' => $city['city_id'] ?? null,
            'date_from' => $from,
            'date_to' => $to,
        ]));
    }

    /**
     * Everything public about one event. Null when Facebook does not show it to a visitor.
     *
     * @return array<string, mixed>|null
     */
    public function event(string $id): ?array
    {
        $body = $this->ask('event/details', ['id' => $id, 'format' => 'camelCase']);

        return is_array($body['data']['event'] ?? null) ? $body['data'] : null;
    }

    public function image(string $url): ?string
    {
        if (! self::isCoverUrl($url)) {
            return null;
        }

        $this->pause();

        try {
            $response = Http::withHeaders([
                'User-Agent' => 'KostaaBot/1.0 (+https://kostaa.bg)',
                'Accept' => 'image/jpeg,image/png,image/webp',
            ])->connectTimeout(10)->timeout(25)->get($url);
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() ? $response->body() : null;
    }

    public static function isCoverUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if ($scheme !== 'https' || $host === '' || str_contains($path, '..')) {
            return false;
        }

        return $host === 'fbcdn.net' || str_ends_with($host, '.fbcdn.net');
    }

    /**
     * @param  array<string, string|null>  $query
     * @return array<string, mixed>
     */
    private function ask(string $route, array $query): array
    {
        $key = config('services.atlas.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('The ATLAS key is missing. The import stopped.');
        }

        $query = array_filter($query, fn (?string $value): bool => $value !== null && $value !== '');
        $response = null;

        for ($try = 1; $try <= 3; $try++) {
            $this->pause();
            $from = microtime(true);

            try {
                $response = Http::withHeaders(['x-api-key' => $key])->acceptJson()
                    ->connectTimeout(15)->timeout(90)->get(self::ROOT.$route, $query);
            } catch (ConnectionException) {
                $response = null;
            }

            if ($this->log !== null) {
                ($this->log)(sprintf('   %s %s %d %.1fs', $route, $query['id'] ?? ($query['query'] ?? 'city').' '.($query['date_from'] ?? '').' '.($query['date_to'] ?? ''), $response?->status() ?? 0, microtime(true) - $from));
            }

            if ($response !== null) {
                $this->account($response);

                if (! in_array($response->status(), self::AGAIN, true)) {
                    break;
                }
            }

            if ($try < 3) {
                $this->wait($response);
            }
        }

        $status = $response?->status() ?? 0;

        if ($status === 402) {
            throw new RuntimeException('ScrapeAtlas has no credits left. The import stopped.');
        }

        if ($status === 401) {
            throw new RuntimeException('ScrapeAtlas refused the ATLAS key. The import stopped.');
        }

        if ($response?->successful()) {
            $this->failures = 0;
            $body = $response->json();

            return is_array($body) ? $body : [];
        }

        // A hidden or deleted event is an answer. Anything else, many times in a row, is a service that is down.
        if (! in_array($status, [400, 403, 404], true) && ++$this->failures >= self::GIVE_UP_AFTER) {
            throw new RuntimeException('ScrapeAtlas does not answer, last with '.$status.'. The import stopped.');
        }

        return ['failed' => true, 'gone' => in_array($status, [403, 404], true)];
    }

    /**
     * The city page and the search describe an event in two ways. Only what both have is kept.
     *
     * @param  array<string, mixed>  $body
     * @return array{rows: list<array<string, mixed>>, cursor: ?string}
     */
    private function page(array $body): array
    {
        $items = $body['data']['items'] ?? $body['events'] ?? [];
        $rows = [];

        foreach (is_array($items) ? $items : [] as $item) {
            $post = $item['post'] ?? null;
            $row = is_array($post)
                ? [
                    'id' => $post['id'] ?? null,
                    'name' => $post['content']['text'] ?? null,
                    'start' => $post['ext']['event']['start_timestamp'] ?? null,
                    'image' => $post['content']['thumbnail_url'] ?? null,
                    'online' => $post['ext']['event']['is_online'] ?? false,
                ]
                : [
                    'id' => $item['id'] ?? null,
                    'name' => $item['name'] ?? null,
                    'start' => $item['start_timestamp'] ?? null,
                    'image' => $item['cover_photo']['photo']['focusImage']['uri'] ?? null,
                    'online' => $item['is_online'] ?? false,
                ];

            if (is_scalar($row['id']) && preg_match('/^\d{5,40}$/', (string) $row['id']) === 1) {
                $rows[] = [
                    'id' => (string) $row['id'],
                    'name' => is_string($row['name']) ? $row['name'] : '',
                    'start' => is_numeric($row['start']) ? (int) $row['start'] : null,
                    'image' => is_string($row['image']) ? $row['image'] : null,
                    'online' => $row['online'] === true,
                ];
            }
        }

        $cursor = $body['cursor'] ?? null;

        if ($this->log !== null) {
            ($this->log)(sprintf('      %d events%s', count($rows), is_string($cursor) && $cursor !== '' ? ', and more' : ''));
        }

        return ['rows' => $rows, 'cursor' => is_string($cursor) && $cursor !== '' ? $cursor : null];
    }

    private function account(Response $response): void
    {
        $this->spent += (int) $response->header('X-Credits-Charged');

        if (is_numeric($response->header('X-Credits-Remaining'))) {
            $this->left = (int) $response->header('X-Credits-Remaining');
        }
    }

    private function wait(?Response $response): void
    {
        $seconds = min(90, max((int) ($response?->header('Retry-After') ?? 0), 15));

        if ((int) config('blip.facebook_pause_ms', 1000) > 0) {
            sleep($seconds);
        }
    }

    private function pause(): void
    {
        $ms = max(0, (int) config('blip.facebook_pause_ms', 1000));

        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }
}
