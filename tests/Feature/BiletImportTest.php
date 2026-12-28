<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Pin;
use App\Models\PinImport;
use App\Models\Setting;
use App\Services\Bilet\Client;
use App\Services\Bilet\EventPage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class BiletImportTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $urls = [];

    /** @var list<array<string, mixed>> */
    private array $queries = [];

    private int $eventHits = 0;

    private bool $faked = false;

    /** @var array<string, mixed> */
    private array $options = [];

    public function test_the_street_is_kept_ahead_of_a_neighbourhood_word(): void
    {
        $this->assertSame(
            'ул. Пиротска 5, София, Център',
            EventPage::addressLine('Център, ул. Пиротска 5', 'София'),
        );
        $this->assertSame('sport', EventPage::categoryFor('<title>Спорт - Търсене | Bilet BG</title>', 'sports-3'));
        $this->assertSame('art', EventPage::categoryFor('<title>Театър - Търсене | Bilet BG</title>', 'theater-2'));
        $this->assertSame('art', EventPage::categoryFor('<title>Прожекция - Търсене | Bilet BG</title>', 'film-21'));
        $this->assertSame('art', EventPage::categoryFor('<title>Изложба - Търсене | Bilet BG</title>', '25'));
        $this->assertSame('event', EventPage::categoryFor('<title>Концерти - Търсене | Bilet BG</title>', 'concerts-4'));
    }

    public function test_search_listings_become_pins_and_sitemap_only_events_stay_unread(): void
    {
        Storage::fake('public');
        Setting::put('import_days_ahead', '1');
        $this->install();

        $this->artisan('pins:import-bilet')->assertSuccessful();

        $live = Pin::query()->where('external_id', 'live-show')->firstOrFail();
        $this->assertSame(Pin::KIND_UPCOMING, $live->kind);
        $this->assertSame('event', $live->category);
        $this->assertSame('bilet', $live->source);
        $this->assertSame('Жив концерт', $live->message);
        $this->assertSame('Тройна вечер.', $live->description);
        $this->assertSame('https://bilet.bg/bg/events/live-show', $live->source_url);
        $this->assertSame('pins/bilet-live-show.jpg', $live->image_path);
        $this->assertSame(180, $live->duration_minutes);
        $this->assertSame('19:00', $live->starts_at->timezone('Europe/Sofia')->format('H:i'));
        $this->assertTrue($live->starts_at->greaterThan(now()->addDays(90)));
        $this->assertTrue($live->isPublic());
        $this->assertEqualsWithDelta(42.69751, $live->latitude, 0.00001);
        $this->assertEqualsWithDelta(23.32382, $live->longitude, 0.00001);
        Storage::disk('public')->assertExists($live->image_path);

        $sport = Pin::query()->where('external_id', 'cup-final')->firstOrFail();
        $this->assertSame('sport', $sport->category);
        $this->assertSame(Pin::KIND_UPCOMING, $sport->kind);

        $play = Pin::query()->where('external_id', 'play-1')->firstOrFail();
        $this->assertSame('art', $play->category);

        $exhibit = Pin::query()->where('external_id', 'exhibit-1')->firstOrFail();
        $this->assertSame('art', $exhibit->category);

        $plain = Pin::query()->where('external_id', 'nowhere')->firstOrFail();
        $this->assertSame(Pin::KIND_UNASSIGNED, $plain->kind);
        $this->assertNull($plain->latitude);
        $this->assertFalse($plain->isPublic());

        $this->assertNull(Pin::query()->where('external_id', 'ended-show')->first());
        $this->assertNull(Pin::query()->where('external_id', 'old-show')->first());
        $this->assertSame(5, Pin::query()->count());

        $device = Device::query()->where('device_hash', hash('sha256', 'kostaa-import:bilet'))->firstOrFail();
        $this->assertSame('Билет', $device->label);
        $this->assertSame($device->device_hash, $live->device_hash);

        $run = PinImport::query()->where('source', 'bilet')->firstOrFail();
        $this->assertTrue($run->successful);
        $this->assertSame(5, $run->pins_count);
        $this->assertSame(1, $run->unassigned_count);

        foreach ($this->urls as $url) {
            $this->assertStringNotContainsString('old-show', $url);
            $this->assertStringNotContainsString('/en/', $url);
            $this->assertStringNotContainsString('/api/', $url);
            $this->assertStringNotContainsString('ended-show.png', $url);
        }

        $this->assertNotEmpty($this->queries);
        $this->assertSame('София', $this->queries[0]['city'] ?? null);
        $this->assertStringContainsString('Пиротска', (string) ($this->queries[0]['street'] ?? ''));
    }

    public function test_the_same_lastmod_is_not_fetched_again(): void
    {
        Storage::fake('public');
        $this->install();
        $this->artisan('pins:import-bilet')->assertSuccessful();

        $events = $this->eventUrls();
        $images = array_values(array_filter($this->urls, fn (string $url): bool => str_contains($url, 'panel.bilet.bg')));
        $this->assertNotEmpty($events);
        $this->assertNotEmpty($images);

        $this->urls = [];
        $this->artisan('pins:import-bilet')->assertSuccessful();

        // Only an event that still has no place is read again.
        $waiting = Pin::query()->where('kind', Pin::KIND_UNASSIGNED)->pluck('source_url')->sort()->values()->all();
        $this->assertNotEmpty($waiting);
        $this->assertSame($waiting, collect($this->eventUrls())->sort()->values()->all());
        foreach ($this->urls as $url) {
            $this->assertStringNotContainsString('panel.bilet.bg', $url);
        }
        $this->assertNotEmpty(array_filter($this->urls, fn (string $url): bool => str_contains($url, '/sitemap.xml')));
        $this->assertSame(1, Pin::query()->where('external_id', 'live-show')->count());
    }

    public function test_a_listed_past_event_is_skipped_and_then_left_alone(): void
    {
        Storage::fake('public');
        $this->install(['only' => 'ended-show']);
        $this->artisan('pins:import-bilet')->assertSuccessful();

        $this->assertSame(0, Pin::query()->count());
        $this->assertSame(['https://bilet.bg/bg/events/ended-show'], $this->eventUrls());

        $this->urls = [];
        $this->artisan('pins:import-bilet')->assertSuccessful();

        $this->assertSame([], $this->eventUrls());
        $this->assertSame(0, Pin::query()->count());
    }

    public function test_an_event_that_has_ended_is_taken_off_the_map(): void
    {
        Storage::fake('public');
        $this->install(['only' => 'live-show']);
        $this->artisan('pins:import-bilet')->assertSuccessful();

        $pin = Pin::query()->where('external_id', 'live-show')->firstOrFail();
        $this->assertTrue($pin->isPublic());

        $this->install([
            'only' => 'live-show',
            'past' => true,
            'lastmod' => '2026-12-05T10:00:00+00:00',
        ]);
        $this->artisan('pins:import-bilet')->assertSuccessful();

        $pin->refresh();
        $this->assertSame('Жив концерт', $pin->message);
        $this->assertTrue($pin->expires_at->lessThanOrEqualTo(now()));
        $this->assertFalse($pin->isPublic());

        $run = PinImport::query()->where('source', 'bilet')->latest('id')->firstOrFail();
        $this->assertTrue($run->successful);
        $this->assertSame(0, $run->pins_count);
    }

    public function test_a_changed_event_keeps_an_admin_placement(): void
    {
        Storage::fake('public');
        $this->install(['only' => 'live-show']);
        $this->artisan('pins:import-bilet')->assertSuccessful();

        $pin = Pin::query()->where('external_id', 'live-show')->firstOrFail();
        $pin->forceFill([
            'latitude' => 43.2,
            'longitude' => 27.9,
            'kind' => Pin::KIND_NORMAL,
            'placed_manually' => true,
        ])->save();

        $this->install([
            'only' => 'live-show',
            'title' => 'НОВО ИМЕ',
            'lastmod' => '2026-12-05T11:00:00+00:00',
        ]);
        $this->artisan('pins:import-bilet')->assertSuccessful();

        $pin->refresh();
        $this->assertSame('НОВО ИМЕ', $pin->message);
        $this->assertEqualsWithDelta(43.2, $pin->latitude, 0.00001);
        $this->assertEqualsWithDelta(27.9, $pin->longitude, 0.00001);
        $this->assertSame(Pin::KIND_NORMAL, $pin->kind);
        $this->assertTrue($pin->placed_manually);
    }

    public function test_a_slow_down_stops_the_import_and_keeps_pins_already_saved(): void
    {
        Storage::fake('public');
        $this->install(['haltAfter' => 1]);

        $this->artisan('pins:import-bilet')->assertFailed();

        $this->assertNotNull(Pin::query()->where('external_id', 'live-show')->first());
        $this->assertNull(Pin::query()->where('external_id', 'cup-final')->first());

        $run = PinImport::query()->where('source', 'bilet')->firstOrFail();
        $this->assertFalse($run->successful);
        $this->assertSame(1, $run->pins_count);
        $this->assertStringContainsString('slow down', (string) $run->error);
    }

    public function test_a_blocked_event_list_stops_the_import(): void
    {
        Storage::fake('public');
        $this->install(['challenge' => true]);

        $this->artisan('pins:import-bilet')->assertFailed();

        $run = PinImport::query()->where('source', 'bilet')->firstOrFail();
        $this->assertFalse($run->successful);
        $this->assertStringContainsString('slow down', (string) $run->error);
        $this->assertSame(0, Pin::query()->count());
        $this->assertSame([], $this->eventUrls());
    }

    public function test_an_empty_live_list_stops_the_import(): void
    {
        Storage::fake('public');
        $this->install(['empty' => true]);

        $this->artisan('pins:import-bilet')->assertFailed();

        $run = PinImport::query()->where('source', 'bilet')->firstOrFail();
        $this->assertFalse($run->successful);
        $this->assertStringContainsString('live events', (string) $run->error);
        $this->assertSame([], $this->eventUrls());
        $this->assertSame(0, Pin::query()->count());
    }

    public function test_the_import_stays_off_until_an_admin_turns_it_on(): void
    {
        Http::preventStrayRequests();

        $this->assertFalse(Setting::enabled('import_bilet_enabled'));

        $this->artisan('pins:import-bilet')
            ->expectsOutputToContain('turned off')
            ->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(0, Pin::query()->count());
        $this->assertSame(0, PinImport::query()->count());

        $this->artisan('pins:import-bilet', ['--enable' => true])->assertFailed();

        $this->assertTrue(Setting::enabled('import_bilet_enabled'));
        $this->assertSame(1, PinImport::query()->count());
    }

    public function test_only_public_pages_are_requested(): void
    {
        Http::preventStrayRequests();
        $client = app(Client::class);

        foreach ([
            'https://bilet.bg/api/events',
            'https://example.com/bg/events/show',
            'https://bilet.bg/en/events/show',
        ] as $url) {
            try {
                $client->get($url);
                $this->fail('Allowed a blocked request: '.$url);
            } catch (RuntimeException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }

        try {
            $client->image('https://bilet.bg/assets/images/bilet-bg-logo.png');
            $this->fail('Allowed a blocked photo');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('event photo', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_search_stops_when_a_page_repeats_or_passes_the_cap(): void
    {
        Storage::fake('public');
        config(['blip.bilet_search_pages' => 2]);
        $this->install(['cap' => true]);
        $this->artisan('pins:import-bilet')->assertSuccessful();

        $this->assertNotNull(Pin::query()->where('external_id', 'show-1')->first());
        $this->assertNotNull(Pin::query()->where('external_id', 'show-2')->first());
        $this->assertNull(Pin::query()->where('external_id', 'show-3')->first());
        foreach ($this->urls as $url) {
            $this->assertStringNotContainsString('page=3', $url);
        }

        $this->urls = [];
        $this->install(['repeat' => true]);
        $this->artisan('pins:import-bilet')->assertSuccessful();

        $this->assertNotNull(Pin::query()->where('external_id', 'live-show')->first());
        foreach ($this->urls as $url) {
            $this->assertStringNotContainsString('page=3', $url);
        }
    }

    public function test_import_runs_on_tuesday_morning(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('pins:import-bilet')
            ->assertSuccessful();

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'pins:import-bilet'));

        $this->assertNotNull($event);
        $this->assertSame('30 6 * * 2,5', $event->expression);
        $this->assertSame('Europe/Sofia', $event->timezone);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function install(array $options = []): void
    {
        $this->options = array_replace([
            'title' => 'Жив концерт',
            'lastmod' => '2026-12-04T10:00:00+00:00',
            'past' => false,
            'haltAfter' => null,
            'challenge' => false,
            'empty' => false,
            'repeat' => false,
            'cap' => false,
            'only' => null,
        ], $options);
        $this->eventHits = 0;
        Setting::put('import_bilet_enabled', '1');

        if ($this->faked) {
            return;
        }

        $this->faked = true;
        Http::preventStrayRequests();
        $jpeg = $this->jpegBytes();

        Http::fake(function (Request $request) use ($jpeg) {
            $url = $request->url();
            $this->urls[] = $url;
            $host = parse_url($url, PHP_URL_HOST) ?? '';
            $path = parse_url($url, PHP_URL_PATH) ?? '';

            if (str_contains($host, 'nominatim.openstreetmap.org')) {
                $this->queries[] = $request->data();
                $city = (string) ($request->data()['city'] ?? '');
                $street = (string) ($request->data()['street'] ?? '');

                if ($street !== '' && $city === 'София') {
                    return Http::response([[
                        'lat' => '42.69751',
                        'lon' => '23.32382',
                        'address' => ['house_number' => '5', 'road' => 'Пиротска', 'city' => 'София'],
                    ]]);
                }

                return Http::response([]);
            }

            if ($host === 'panel.bilet.bg') {
                return Http::response($jpeg, 200, ['Content-Type' => 'image/png']);
            }

            if ($this->options['challenge'] === true) {
                return Http::response('<html><title>Just a moment...</title></html>', 200);
            }

            if ($path === '/sitemap.xml') {
                return Http::response($this->sitemap());
            }

            if (str_starts_with($path, '/bg/search/')) {
                return Http::response($this->searchHtml($path, $url));
            }

            if (str_starts_with($path, '/bg/events/')) {
                $this->eventHits++;
                $haltAfter = $this->options['haltAfter'];

                if (is_int($haltAfter) && $this->eventHits > $haltAfter) {
                    return Http::response('slow', 429);
                }

                return Http::response($this->eventHtml($path));
            }

            return Http::response('missing', 404);
        });
    }

    private function sitemap(): string
    {
        $lastmod = (string) $this->options['lastmod'];
        $slugs = $this->options['cap'] === true
            ? ['show-1', 'show-2', 'show-3']
            : ['live-show', 'cup-final', 'play-1', 'exhibit-1', 'nowhere', 'ended-show', 'old-show'];

        if (is_string($this->options['only'])) {
            $slugs = [$this->options['only'], 'old-show'];
        }

        $searches = $this->options['cap'] === true || $this->options['repeat'] === true
            ? ['concerts-4']
            : ['concerts-4', 'sports-3', 'theater-2', '25', 'workshop-12'];

        $xml = '<urlset>';

        foreach ($slugs as $slug) {
            $stamp = $slug === 'live-show' || str_starts_with($slug, 'show-') ? $lastmod : '2026-12-04T09:00:00+00:00';
            $xml .= '<url><loc>https://bilet.bg/bg/events/'.$slug.'</loc><lastmod>'.$stamp.'</lastmod></url>';
        }

        $xml .= '<url><loc>https://bilet.bg/en/events/live-show</loc><lastmod>'.$lastmod.'</lastmod></url>';

        foreach ($searches as $search) {
            $xml .= '<url><loc>https://bilet.bg/bg/search/'.$search.'</loc><lastmod>2026-01-28T09:35:00+00:00</lastmod></url>';
        }

        return $xml.'</urlset>';
    }

    private function searchHtml(string $path, string $url): string
    {
        $category = basename($path);
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $page = max(1, (int) ($query['page'] ?? 1));

        if ($this->options['empty'] === true) {
            return $this->searchDocument($category, [], null);
        }

        if ($this->options['cap'] === true) {
            return $this->searchDocument($category, ['show-'.$page], $page + 1);
        }

        if ($this->options['repeat'] === true) {
            return $this->searchDocument($category, ['live-show'], $page + 1);
        }

        if (is_string($this->options['only'])) {
            $slug = $this->options['only'];

            return $category === 'concerts-4'
                ? $this->searchDocument($category, [$slug], null)
                : $this->searchDocument($category, [], null);
        }

        $slugs = match ($category) {
            'concerts-4' => ['live-show', 'cup-final', 'nowhere', 'ended-show'],
            'sports-3' => ['cup-final'],
            'theater-2' => ['play-1'],
            '25' => ['exhibit-1'],
            default => [],
        };

        return $this->searchDocument($category, $slugs, null);
    }

    /**
     * @param  list<string>  $slugs
     */
    private function searchDocument(string $category, array $slugs, ?int $nextPage): string
    {
        $title = match ($category) {
            'sports-3' => 'Спорт - Търсене | Bilet BG',
            'theater-2' => 'Театър - Търсене | Bilet BG',
            '25' => 'Изложба - Търсене | Bilet BG',
            'workshop-12' => 'Работилници - Търсене | Bilet BG',
            default => 'Концерти - Търсене | Bilet BG',
        };
        $html = '<html><title>'.$title.'</title>';

        foreach ($slugs as $slug) {
            $html .= '<a href="/bg/events/'.$slug.'">'.$slug.'</a>';
        }

        if ($nextPage !== null) {
            $html .= '<a href="/bg/search/'.$category.'?page='.$nextPage.'">Следваща страница</a>';
        }

        return $html.'</html>';
    }

    private function eventHtml(string $path): string
    {
        $slug = EventPage::slug('https://bilet.bg'.$path);
        $start = now('Europe/Sofia')->addDays(200)->setTime(19, 0, 0);
        $end = $start->copy()->addHours(3);
        $title = (string) $this->options['title'];
        $place = true;
        $image = 'https://panel.bilet.bg/media/events/'.$slug.'.png';

        if ($slug === 'ended-show' || $this->options['past'] === true) {
            $start = now('Europe/Sofia')->subDays(3)->setTime(18, 0, 0);
            $end = now('Europe/Sofia')->subDay()->setTime(21, 0, 0);
            $title = 'Минало събитие';
        }

        if ($slug === 'nowhere') {
            $place = false;
            $image = null;
            $title = 'Без място';
        }

        if ($slug === 'cup-final') {
            $title = 'Финал';
        }

        if ($slug === 'play-1') {
            $title = 'Пиеса';
        }

        if ($slug === 'exhibit-1') {
            $title = 'Изложба';
        }

        if (str_starts_with($slug, 'show-')) {
            $title = 'Страница '.$slug;
        }

        $event = [
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => $title,
            'description' => 'Тройна вечер.',
            'startDate' => $start->toIso8601String(),
            'endDate' => $end->toIso8601String(),
        ];

        if ($image !== null) {
            $event['image'] = [$image];
        }

        if ($place) {
            $event['location'] = [
                '@type' => 'Place',
                'name' => 'Пиротска 5 ивент център',
                'address' => [
                    '@type' => 'PostalAddress',
                    'streetAddress' => 'Център, ул. Пиротска 5',
                    'addressLocality' => 'София',
                ],
            ];
        }

        return '<html><script type="application/ld+json">'.json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).'</script></html>';
    }

    /**
     * @return list<string>
     */
    private function eventUrls(): array
    {
        return array_values(array_filter(
            $this->urls,
            fn (string $url): bool => str_contains($url, '/bg/events/'),
        ));
    }

    private function jpegBytes(): string
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagejpeg($image, null, 80);
        imagedestroy($image);

        return (string) ob_get_clean();
    }
}
