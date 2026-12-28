<?php

namespace Tests\Feature;

use App\Support\EmbedUrl;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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
            ->assertSee('call_to_action', false)
            ->assertSee('starts_at', false)
            ->assertSee(route('embed.partner', 'makaroon'), false)
            ->assertSee('/embed?data=https://example.com/places.json', false)
            ->assertDontSee('/embed/pins', false)
            ->assertDontSee('/embed/clusters', false)
            ->assertSee(route('contact'), false);
    }

    public function test_the_old_addresses_lead_to_the_one_map(): void
    {
        $this->get('/embed/pins/makaroon')->assertRedirect('/embed/makaroon');
        $this->get('/embed/clusters/makaroon')->assertRedirect('/embed/makaroon');
        $this->get('/embed/pins?data=https%3A%2F%2Fexample.com%2Fa.json')->assertRedirect('/embed?data=https%3A%2F%2Fexample.com%2Fa.json');
    }

    public function test_a_blank_embed_opens_the_docs(): void
    {
        $this->get('/embed')->assertRedirect(route('embeds'));
    }

    public function test_a_private_address_is_refused(): void
    {
        EmbedUrl::$addresses = fn (string $host): array => ['127.0.0.1'];

        $this->get('/embed?data='.urlencode('https://example.com/places.json'))
            ->assertStatus(422)
            ->assertSee('публичен https');

        $this->get('/embed?data='.urlencode('http://example.com/places.json'))
            ->assertStatus(422);

        $this->get('/embed?data='.urlencode('https://user:pass@example.com/places.json'))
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
                        'category' => 'Концерт',
                        'starts_at' => '2027-01-10 20:00',
                        'ends_at' => 'скоро',
                    ],
                    ['id' => '', 'title' => 'Празно', 'latitude' => 42, 'longitude' => 23],
                ],
            ]),
        ]);

        $url = 'https://cdn.example/places.json';
        $this->get('/embed?data='.urlencode($url))
            ->assertOk()
            ->assertSee('noindex', false)
            ->assertSee('KOSTAA_FEED', false)
            ->assertDontSee('id="admin-dock"', false)
            ->assertSee('embed\/items?data=', false);

        $first = $this->getJson('/embed/items?data='.urlencode($url))->assertOk();
        $this->assertSame('Едно', $first->json('items.0.title'));
        $this->assertNull($first->json('items.0.image'));
        $this->assertSame('Здравей', $first->json('items.0.summary'));
        $this->assertSame('Концерт', $first->json('items.0.category'));
        $this->assertSame('2027-01-10T18:00:00+00:00', $first->json('items.0.starts_at'));
        $this->assertNull($first->json('items.0.ends_at'));
        $this->assertSame('https://example.com/a', $first->json('items.0.call_to_action.url'));
        $this->assertCount(1, $first->json('items'));

        $this->getJson('/embed/items?data='.urlencode($url))->assertOk();
        Http::assertSentCount(1);
    }

    public function test_makaroon_keeps_its_feed_and_buys_from_the_seo_url(): void
    {
        Http::preventStrayRequests();
        $this->get('/embed/makaroon')
            ->assertOk()
            ->assertSee('Makaroon — Kostaa')
            ->assertSee('embed\/makaroon\/items', false)
            ->assertSee('id="days"', false)
            ->assertSee('id="panel-action"', false)
            ->assertSee('/map.js', false);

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

    public function test_the_photos_of_a_partner_get_a_small_copy(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(900, 600);
        ob_start();
        imagejpeg($image);
        Http::fake([
            'https://makaroon.bg/image/*' => Http::response((string) ob_get_clean()),
            'https://makaroon.bg/*' => Http::response([[
                'product_id' => '52',
                'name' => '&quot;Полет&quot; с балон',
                'latitude' => '42.15',
                'longitude' => '24.75',
                'image' => 'https://makaroon.bg/image/a.jpg',
            ]]),
        ]);

        $item = $this->getJson('/embed/makaroon/items')->assertOk()->json('items.0');
        $this->assertSame('"Полет" с балон', $item['title']);
        $this->assertNull($item['thumb']);

        Storage::disk('public')->put('embed-thumbs/makaroon/old.webp', 'x');
        $this->artisan('embeds:make-thumbs')->expectsOutput('makaroon: made 1, failed 0, left 0, deleted 1.')->assertSuccessful();
        $this->artisan('embeds:make-thumbs')->expectsOutput('makaroon: made 0, failed 0, left 0, deleted 0.')->assertSuccessful();

        $thumb = $this->getJson('/embed/makaroon/items')->assertOk()->json('items.0.thumb');
        $file = Storage::disk('public')->files('embed-thumbs/makaroon')[0];
        $this->assertStringEndsWith('/storage/'.$file.'?v=1', $thumb);
        $this->assertSame(252, getimagesizefromstring((string) Storage::disk('public')->get($file))[0]);
        // The list was read once and the photo once.
        Http::assertSentCount(2);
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
