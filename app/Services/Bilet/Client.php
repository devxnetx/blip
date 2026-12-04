<?php

namespace App\Services\Bilet;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Client
{
    /**
     * Live events only. The sitemap still rewrites lastmod on shows that ended years ago,
     * so a search page is what decides the event is on sale. lastmod only decides a refetch.
     *
     * @return list<array{slug: string, url: string, category: string, lastmod: ?string}>
     */
    public function catalog(): array
    {
        $body = $this->get('https://bilet.bg/sitemap.xml');

        if (! is_string($body) || ! str_contains($body, '<loc>')) {
            throw new RuntimeException('Bilet BG did not return the event list. The import stopped.');
        }

        $lastmods = [];
        $searches = [];

        preg_match_all(
            '#<loc>\s*(https://(?:www\.)?bilet\.bg([^<\s]*))\s*</loc>\s*<lastmod>\s*([^<\s]+)\s*</lastmod>#i',
            $body,
            $matches,
            PREG_SET_ORDER,
        );

        foreach ($matches as $match) {
            $path = $match[2];
            $lastmod = $match[3];

            if (preg_match('#^/bg/events/([a-z0-9-]+)/?$#i', $path, $slug) === 1) {
                $lastmods[strtolower($slug[1])] = $lastmod;
            } elseif (preg_match('#^/bg/search/([a-z0-9-]+)/?$#i', $path, $search) === 1) {
                $searches[strtolower($search[1])] = true;
            }
        }

        if ($lastmods === [] || $searches === []) {
            throw new RuntimeException('Bilet BG did not return the event list. The import stopped.');
        }

        $active = [];

        foreach (array_keys($searches) as $category) {
            $page = $this->search($category);

            if ($page === null) {
                continue;
            }

            $mapped = EventPage::categoryFor($page['html'], $category);

            foreach ($page['slugs'] as $slug) {
                $active[$slug] = isset($active[$slug])
                    ? EventPage::prefer($active[$slug], $mapped)
                    : $mapped;
            }
        }

        if ($active === []) {
            throw new RuntimeException('Bilet BG did not return any live events. The import stopped.');
        }

        $rows = [];

        foreach ($active as $slug => $category) {
            $rows[] = [
                'slug' => $slug,
                'url' => 'https://bilet.bg/bg/events/'.$slug,
                'category' => $category,
                'lastmod' => $lastmods[$slug] ?? null,
            ];
        }

        return $rows;
    }

    public function get(string $url): ?string
    {
        $this->assertPage($url);
        $this->pause();

        $path = parse_url($url, PHP_URL_PATH) ?? '';
        $timeout = $path === '/sitemap.xml' ? 90 : 60;

        try {
            $response = Http::withHeaders([
                'User-Agent' => 'KostaaBot/1.0 (+https://kostaa.space)',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'bg',
            ])->connectTimeout(10)->timeout($timeout)->get($url);
        } catch (ConnectionException) {
            throw new RuntimeException('Bilet BG did not answer. The import stopped.');
        }

        if (in_array($response->status(), [429, 503], true) || $this->challenged($response->status(), $response->body())) {
            throw new RuntimeException('Bilet BG asked us to slow down. The import stopped.');
        }

        if (! $response->successful()) {
            return null;
        }

        $body = $response->body();

        if ($this->challenged($response->status(), $body)) {
            throw new RuntimeException('Bilet BG asked us to slow down. The import stopped.');
        }

        return $body;
    }

    public function image(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);
        $path = parse_url($url, PHP_URL_PATH) ?? '';

        if ($host !== 'panel.bilet.bg' || preg_match('#^/media/events/[A-Za-z0-9._-]+\.(jpe?g|png|webp)$#', $path) !== 1) {
            throw new RuntimeException('Only an event photo can be fetched.');
        }

        $this->pause();

        try {
            $response = Http::withHeaders([
                'User-Agent' => 'KostaaBot/1.0 (+https://kostaa.space)',
                'Accept' => 'image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
                'Referer' => 'https://bilet.bg/',
            ])->connectTimeout(10)->timeout(25)->get($url);
        } catch (ConnectionException) {
            return null;
        }

        if (in_array($response->status(), [429, 503], true)) {
            throw new RuntimeException('Bilet BG asked us to slow down. The import stopped.');
        }

        if (! $response->successful()) {
            return null;
        }

        return $response->body();
    }

    /**
     * One category, walked until the next page adds nothing. A missing category is skipped.
     *
     * @return array{html: string, slugs: list<string>}|null
     */
    private function search(string $category): ?array
    {
        $found = [];
        $cap = max(1, (int) config('blip.bilet_search_pages', 80));
        $page = 1;
        $firstHtml = null;

        while ($page <= $cap) {
            $url = 'https://bilet.bg/bg/search/'.$category.($page === 1 ? '' : '?page='.$page);
            $html = $this->get($url);

            if (! is_string($html) || $html === '') {
                return $found === [] ? null : ['html' => (string) $firstHtml, 'slugs' => array_keys($found)];
            }

            $firstHtml ??= $html;
            $fresh = 0;

            foreach (EventPage::eventSlugs($html) as $slug) {
                if (! isset($found[$slug])) {
                    $found[$slug] = true;
                    $fresh++;
                }
            }

            if ($fresh === 0) {
                break;
            }

            $next = EventPage::nextPage($html, $category, $page);

            if ($next === null || $next > $cap) {
                break;
            }

            $page = $next;
        }

        if (! is_string($firstHtml) || $found === []) {
            return null;
        }

        return ['html' => $firstHtml, 'slugs' => array_keys($found)];
    }

    private function assertPage(string $url): void
    {
        $host = parse_url($url, PHP_URL_HOST);
        $path = parse_url($url, PHP_URL_PATH) ?? '';
        $query = parse_url($url, PHP_URL_QUERY);

        if (! in_array($host, ['bilet.bg', 'www.bilet.bg'], true)) {
            throw new RuntimeException('The importer only reads bilet.bg.');
        }

        if (str_starts_with($path, '/api/')) {
            throw new RuntimeException('The importer does not call the Bilet BG API.');
        }

        if (is_string($query) && $query !== '' && preg_match('/^page=\d+$/', $query) !== 1) {
            throw new RuntimeException('The importer only reads the event list, search pages, and event pages.');
        }

        $allowed = $path === '/sitemap.xml'
            || preg_match('#^/bg/search/[a-z0-9-]+/?$#i', $path) === 1
            || preg_match('#^/bg/events/[a-z0-9-]+/?$#i', $path) === 1;

        if (! $allowed) {
            throw new RuntimeException('The importer only reads the event list, search pages, and event pages.');
        }
    }

    private function challenged(int $status, string $body): bool
    {
        if ($status === 403) {
            return true;
        }

        $head = substr($body, 0, 4000);

        return str_contains($head, 'Just a moment')
            || str_contains($head, 'cf-challenge')
            || str_contains($head, 'challenge-platform');
    }

    private function pause(): void
    {
        $ms = max(0, (int) config('blip.bilet_pause_ms', 2000));

        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }
}
