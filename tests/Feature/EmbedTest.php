<?php

namespace Tests\Feature;

use App\Support\EmbedUrl;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmbedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        EmbedUrl::$addresses = fn (string $host): array => ['93.184.216.34'];
    }

    protected function tearDown(): void
    {
        EmbedUrl::$addresses = null;
        parent::tearDown();
    }

    public function test_the_docs_explain_the_json_and_sit_the_link_beside_api(): void
    {
        $this->get('/embeds')
            ->assertOk()
            ->assertSee('>API</a>', false)
            ->assertSeeInOrder(['>API</a>', '>Embeds</a>'], false)
            ->assertSee('call_to_action', false)
            ->assertSee('https://example.com/places.json', false)
            ->assertSee(route('embed.clusters.partner', 'makaroon'), false)
            ->assertSee('/embed/pins?data=', false)
            ->assertSee('/embed/clusters?data=', false)
            ->assertSee('Виж Makaroon')
            ->assertSee(route('contact'), false)
            ->assertSee('id="nav-embed"', false);
    }

    public function test_a_blank_embed_opens_the_docs(): void
    {
        $this->get('/embed')->assertRedirect(route('embeds'));
    }

    public function test_a_private_address_is_refused(): void
    {
        EmbedUrl::$addresses = fn (string $host): array => ['127.0.0.1'];

        $this->get('/embed/pins?data='.urlencode('https://example.com/places.json'))
            ->assertStatus(422)
            ->assertSee('публичен https');

        $this->get('/embed/clusters?data='.urlencode('http://example.com/places.json'))
            ->assertStatus(422);

        $this->get('/embed/pins?data='.urlencode('https://user:pass@example.com/places.json'))
            ->assertStatus(422);
    }

    public function test_a_standard_feed_is_cached_and_cleaned(): void
    {
        Http::fake([
            'https://cdn.example/places.json' => Http::response([
                'version' => 1,
                'items' => [
                    [
                        'id' => '1',
                        'title' => 'Едно',
                        'latitude' => 42.7,
                        'longitude' => 23.3,
                        'image' => 'http://cdn.example/a.jpg',
                        'summary' => '<b>Здравей</b>',
                        'price' => '10 €',
                        'call_to_action' => ['label' => 'Виж', 'url' => 'https://example.com/a'],
                    ],
                    ['id' => '', 'title' => 'Празно', 'latitude' => 42, 'longitude' => 23],
                ],
            ]),
        ]);

        $url = 'https://cdn.example/places.json';
        $this->get('/embed/pins?data='.urlencode($url))
            ->assertOk()
            ->assertSee('noindex', false)
            ->assertSee('data-mode="pins"', false)
            ->assertSee('/embed/items?data=', false);

        $this->get('/embed?data='.urlencode($url))
            ->assertRedirect(route('embed.pins', ['data' => $url]));

        $first = $this->getJson('/embed/items?data='.urlencode($url))->assertOk();
        $this->assertSame('Едно', $first->json('items.0.title'));
        $this->assertNull($first->json('items.0.image'));
        $this->assertSame('Здравей', $first->json('items.0.summary'));
        $this->assertSame('https://example.com/a', $first->json('items.0.call_to_action.url'));
        $this->assertCount(1, $first->json('items'));

        $this->getJson('/embed/items?data='.urlencode($url))->assertOk();
        Http::assertSentCount(1);
    }

    public function test_makaroon_keeps_its_feed_and_buys_from_the_seo_url(): void
    {
        Http::preventStrayRequests();
        $this->get('/embed/makaroon')->assertRedirect(route('embed.clusters.partner', 'makaroon'));

        $this->get('/embed/clusters/makaroon')
            ->assertOk()
            ->assertSee('Makaroon — Kostaa')
            ->assertSee('/embed/makaroon/items', false)
            ->assertSee('data-mode="clusters"', false)
            ->assertSee('embed.js', false)
            ->assertSee('id="open-pins"', false)
            ->assertSee('id="city-bar"', false)
            ->assertSee('id="sheet"', false)
            ->assertSee('bubble-wrap', false)
            ->assertSee('fan-stack', false)
            ->assertDontSee('id="embed-card"', false);

        $this->get('/embed/pins/makaroon')
            ->assertOk()
            ->assertSee('data-mode="pins"', false);

        $script = file_get_contents(public_path('embed.js'));
        $this->assertStringContainsString('KostaaPins.groupOverlapping', $script);
        $this->assertStringContainsString('VENDOR_METERS = 40', $script);
        $this->assertStringContainsString('CLUSTER_REACH = 32', $script);
        $this->assertStringContainsString('FAR_CELL = 1.3', $script);
        $this->assertStringContainsString('Стара Загора', $script);
        $this->assertStringContainsString('city-count', $script);
        $this->assertStringNotContainsString('circle-color', $script);

        $this->get('/embed/missing')->assertNotFound();

        Http::fake([
            'https://makaroon.bg/*' => Http::response([[
                'product_id' => '52',
                'name' => 'Полет с балон',
                'latitude' => '42.15',
                'longitude' => '24.75',
                'image' => 'https://makaroon.bg/image/a.jpg',
                'meta_description' => '<p>Кратко</p>',
                'price' => '149',
                'seo_url' => 'polet-s-balon',
                'product_url' => 'https://makaroon.bg/wrong',
            ]]),
        ]);

        $this->getJson('/embed/makaroon/items')
            ->assertOk()
            ->assertJsonPath('items.0.title', 'Полет с балон')
            ->assertJsonPath('items.0.price', '149.00 €')
            ->assertJsonPath('items.0.summary', 'Кратко')
            ->assertJsonPath('items.0.call_to_action.label', 'Купи')
            ->assertJsonPath('items.0.call_to_action.url', 'https://makaroon.bg/polet-s-balon')
            ->assertJsonPath('items.0.image', 'https://makaroon.bg/image/a.jpg');
    }

    public function test_a_feed_that_redirects_or_is_not_json_is_refused(): void
    {
        Http::fake([
            'https://cdn.example/go.json' => Http::response('', 302, ['Location' => 'https://cdn.example/next.json']),
            'https://cdn.example/text.json' => Http::response('hello', 200),
            'https://cdn.example/old.json' => Http::response(['version' => 2, 'items' => []]),
        ]);

        $this->getJson('/embed/items?data='.urlencode('https://cdn.example/go.json'))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Адресът не трябва да пренасочва.');

        $this->getJson('/embed/items?data='.urlencode('https://cdn.example/text.json'))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Файлът не е JSON.');

        $this->getJson('/embed/items?data='.urlencode('https://cdn.example/old.json'))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Този JSON е от друга версия.');
    }

    public function test_a_view_loads_only_the_points_inside_it(): void
    {
        Http::fake([
            'https://cdn.example/split.json' => Http::response([
                'version' => 1,
                'items' => [
                    ['id' => '1', 'title' => 'София', 'latitude' => 42.6977, 'longitude' => 23.3219],
                    ['id' => '2', 'title' => 'Варна', 'latitude' => 43.2141, 'longitude' => 27.9147],
                ],
            ]),
        ]);

        $url = 'https://cdn.example/split.json';
        $box = http_build_query([
            'data' => $url,
            'north' => 42.8,
            'south' => 42.6,
            'east' => 23.5,
            'west' => 23.2,
        ]);

        $scoped = $this->getJson('/embed/items?'.$box)->assertOk();
        $this->assertSame(['София'], array_column($scoped->json('items'), 'title'));
        $this->assertSame(1, collect($scoped->json('cities'))->firstWhere('name', 'София')['count']);
        $this->assertSame(1, collect($scoped->json('cities'))->firstWhere('name', 'Варна')['count']);
    }
}
