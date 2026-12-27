<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Device;
use App\Models\DeviceBlock;
use App\Models\Pin;
use App\Models\Reply;
use App\Models\Setting;
use App\Models\User;
use App\Services\AktualniteNovini\EventRecord;
use App\Services\FacebookEvents\Client as FacebookClient;
use App\Services\FacebookEvents\Importer as FacebookImporter;
use App\Services\KupiBileti\EventPage;
use App\Support\EmbedException;
use App\Support\EmbedUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class BugFixTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_note_cannot_ping_the_whole_discord_server(): void
    {
        config(['blip.discord_bot_token' => 'bot-token', 'blip.discord_guild_id' => '1']);
        Http::fake([
            'https://discord.com/api/v10/guilds/1/channels' => Http::response([['id' => '7', 'type' => 0, 'name' => 'софия']]),
            'https://discord.com/api/v10/channels/7/messages' => Http::response(['id' => 'm']),
        ]);

        $this->postNote(['message' => '@everyone елате'])->assertCreated();

        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/channels/7/messages')
            && $request['allowed_mentions'] === ['parse' => []]);
    }

    public function test_a_banned_device_cannot_reply(): void
    {
        $pin = $this->note();
        $device = (string) Str::uuid();
        Device::record(hash('sha256', $device))->ban();

        $this->withHeader('X-Device-Id', $device)
            ->postJson('/api/pins/'.$pin->id.'/replies', ['message' => 'Пак съм тук'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('device');
        $this->assertSame(0, Reply::query()->count());
    }

    public function test_the_word_filter_covers_replies(): void
    {
        Setting::put('offensive_words', 'гадост');
        $pin = $this->note();

        $this->withHeader('X-Device-Id', (string) Str::uuid())
            ->postJson('/api/pins/'.$pin->id.'/replies', ['message' => 'Каква гадост!'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('message');
    }

    public function test_replies_from_a_blocked_device_are_hidden_from_the_person_who_blocked_it(): void
    {
        $pin = $this->note();
        $viewer = (string) Str::uuid();
        $blocked = hash('sha256', (string) Str::uuid());
        Reply::query()->create(['pin_id' => $pin->id, 'device_hash' => $blocked, 'message' => 'Досада', 'author_only' => false]);
        DeviceBlock::query()->create(['blocker_hash' => hash('sha256', $viewer), 'blocked_hash' => $blocked]);

        $this->withHeader('X-Device-Id', $viewer)->getJson('/api/pins/'.$pin->id.'/replies')->assertJsonCount(0, 'replies');
        $this->withHeader('X-Device-Id', (string) Str::uuid())->getJson('/api/pins/'.$pin->id.'/replies')->assertJsonCount(1, 'replies');
    }

    public function test_a_wrong_date_does_not_leave_a_photo_behind(): void
    {
        Storage::fake('local');

        $this->postNote([
            'kind' => 'upcoming',
            'starts_at' => now()->subDay()->toIso8601String(),
            'image' => UploadedFile::fake()->image('a.jpg'),
        ])->assertUnprocessable();

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_photo_with_too_many_pixels_is_refused(): void
    {
        $this->postNote(['image' => UploadedFile::fake()->image('wide.jpg', 5000, 10)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image' => 'Снимката е твърде голяма.']);
    }

    public function test_people_never_see_an_internal_error_message(): void
    {
        $this->withHeader('X-Device-Id', (string) Str::uuid())
            ->postJson('/api/pins/999999/report', ['reason' => 'offensive'])
            ->assertNotFound()
            ->assertExactJson(['message' => 'Този пин вече го няма.']);
        $this->getJson('/api/pins/abc')->assertNotFound();

        for ($i = 0; $i < 11; $i++) {
            $last = $this->postJson('/api/crashes', ['message' => 'x']);
        }

        $last->assertTooManyRequests()
            ->assertExactJson(['message' => 'Твърде много опити. Изчакай една минута.'])
            ->assertHeader('Retry-After');
    }

    public function test_the_partner_api_counts_and_pages_past_a_thousand_events(): void
    {
        $rows = [];
        for ($i = 0; $i < 1010; $i++) {
            $rows[] = [
                'device_hash' => hash('sha256', 'kostaa-import:bilet'), 'message' => 'Събитие '.$i, 'kind' => 'upcoming',
                'source' => 'bilet', 'external_id' => 'p'.$i, 'latitude' => 42.7, 'longitude' => 23.3,
                'starts_at' => now()->addDay()->addMinutes($i), 'duration_minutes' => 60, 'expires_at' => now()->addDays(5),
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        foreach (array_chunk($rows, 50) as $chunk) {
            Pin::query()->insert($chunk);
        }
        [, $key] = ApiKey::issue('Partner');

        $this->withHeader('Authorization', 'Bearer '.$key)->getJson('/api/v1/events?limit=100&page=11')
            ->assertOk()
            ->assertJsonPath('total', 1010)
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('data.9.title', 'Събитие 1009');
    }

    public function test_one_unreadable_date_does_not_stop_an_import(): void
    {
        $this->assertNull(EventRecord::from(['id' => 1, 'title' => 'Концерт', 'utc_start_date' => 'скоро']));
        $event = EventRecord::from(['id' => 1, 'title' => 'Концерт', 'utc_start_date' => '2027-01-05 17:00:00', 'utc_end_date' => '??']);
        $this->assertSame('2027-01-05 17:00', $event?->startsAt->format('Y-m-d H:i'));
    }

    public function test_a_cancelled_ticketed_event_has_already_ended(): void
    {
        $page = fn (string $status): string => '<script type="application/ld+json">'.json_encode([
            '@type' => 'Event', 'name' => 'Концерт', 'startDate' => now()->addWeek()->toIso8601String(),
            'eventStatus' => 'https://schema.org/'.$status,
        ]).'</script>';

        $this->assertTrue(EventPage::parse($page('EventCancelled'), 'https://kupibileti.bg/events/koncert/')->endsAt->isPast());
        $this->assertTrue(EventPage::parse($page('EventScheduled'), 'https://kupibileti.bg/events/koncert/')->endsAt->isFuture());
    }

    public function test_a_facebook_event_cancelled_after_import_leaves_the_map(): void
    {
        config(['blip.facebook_cities' => [['name' => 'Варна', 'url' => 'https://x', 'query' => 'Varna', 'city_id' => '9', 'latitude' => 43.2, 'longitude' => 27.9, 'match' => ['varna']]]]);
        $row = [
            'id' => '55501', 'name' => 'Морски концерт', 'start_utc' => now()->addDays(3)->getTimestamp(), 'city_id' => '9',
            'latitude' => 43.2, 'longitude' => 27.9, 'is_canceled' => false,
        ];
        $client = $this->mock(FacebookClient::class);
        $client->shouldReceive('events')->andReturn([$row], [[...$row, 'is_canceled' => true]]);

        app(FacebookImporter::class)->run();
        $pin = Pin::query()->where('external_id', '55501')->firstOrFail();
        $this->assertTrue($pin->isPublic());

        app(FacebookImporter::class)->run();
        $this->assertFalse($pin->fresh()->isPublic());
    }

    public function test_a_new_admin_password_signs_out_other_sessions_but_not_this_one(): void
    {
        $admin = User::query()->where('name', 'devxnetx')->firstOrFail();
        $admin->forceFill(['password' => 'first-long-password'])->save();
        $this->post('/admin/login', ['name' => 'devxnetx', 'password' => 'first-long-password'])->assertRedirect('/admin/devices');
        $this->get('/admin/users')->assertOk();

        $this->put('/admin/users/'.$admin->id, [
            'name' => 'devxnetx', 'password' => 'second-long-password', 'password_confirmation' => 'second-long-password',
        ])->assertRedirect();
        $this->app['auth']->forgetGuards();
        $this->get('/admin/users')->assertOk();

        // The password now changes in another session.
        $admin->fresh()->forceFill(['password' => 'third-long-password'])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/admin/users')->assertRedirect();
        $this->app['auth']->forgetGuards();
        $this->get('/admin/users')->assertRedirect('/admin/login');
    }

    public function test_an_embed_uses_the_address_that_was_checked(): void
    {
        EmbedUrl::$addresses = fn (): array => ['93.184.216.34'];
        $this->assertSame('93.184.216.34', EmbedUrl::resolve('https://partner.example/feed.json')['ip']);

        foreach (['10.0.0.5', '127.0.0.1', '169.254.169.254', '100.64.0.1', '::1', '::ffff:10.0.0.5'] as $private) {
            EmbedUrl::$addresses = fn (): array => ['93.184.216.34', $private];

            try {
                EmbedUrl::resolve('https://partner.example/feed.json');
                $this->fail($private.' was allowed.');
            } catch (EmbedException) {
                $this->addToAssertionCount(1);
            }
        }

        EmbedUrl::$addresses = null;
    }

    public function test_a_person_keeps_seeing_their_own_far_pin_in_a_crowded_city(): void
    {
        $device = (string) Str::uuid();
        $mine = $this->note();
        $mine->forceFill([
            'device_hash' => hash('sha256', $device),
            'message' => 'Рожден ден',
            'kind' => Pin::KIND_UPCOMING,
            'starts_at' => now()->addDays(60),
            'expires_at' => now()->addDays(61),
        ])->save();
        $box = '/api/pins?north=43&south=42&east=24&west=23';

        // A quiet city shows everything to everyone.
        $this->getJson($box)->assertOk()->assertJsonCount(1, 'pins');
        $this->withHeader('X-Device-Id', (string) Str::uuid())->getJson($box)->assertJsonCount(1, 'pins');

        foreach (range(1, 51) as $index) {
            $this->note()->forceFill([
                'message' => 'Пълнеж '.$index,
                'latitude' => 42.6977,
                'longitude' => 23.3219,
                'kind' => Pin::KIND_UPCOMING,
                'starts_at' => now()->addDays(3),
                'expires_at' => now()->addDays(4),
            ])->save();
        }
        \App\Support\MapCache::forget();

        $this->withHeader('X-Device-Id', $device)->getJson($box)->assertJsonFragment(['message' => 'Рожден ден']);
        $this->withHeader('X-Device-Id', (string) Str::uuid())->getJson($box)->assertJsonMissing(['message' => 'Рожден ден']);
    }

    public function test_an_event_found_under_the_wrong_city_is_saved_under_its_own(): void
    {
        config(['blip.facebook_cities' => [
            ['name' => 'София', 'url' => 'https://x', 'query' => 'Sofia', 'city_id' => '1', 'latitude' => 42.7, 'longitude' => 23.3, 'match' => ['sofia']],
            ['name' => 'Варна', 'url' => 'https://y', 'query' => 'Varna', 'city_id' => '9', 'latitude' => 43.2, 'longitude' => 27.9, 'match' => ['varna']],
        ]]);
        $client = $this->mock(FacebookClient::class);
        // Facebook answers the search for Sofia with an event in Varna, and then lists it under Varna too.
        $client->shouldReceive('events')->twice()->andReturn([[
            'id' => '55502', 'name' => 'Морски концерт', 'start_utc' => now()->addDays(3)->getTimestamp(), 'city_id' => '9',
            'latitude' => 43.2, 'longitude' => 27.9,
        ]]);

        app(FacebookImporter::class)->run();

        $this->assertSame(1, Pin::query()->where('external_id', '55502')->count());
    }

    public function test_a_silent_discord_does_not_strip_the_trello_labels(): void
    {
        config([
            'blip.discord_bot_token' => 't', 'blip.discord_guild_id' => '1', 'blip.discord_bug_channel_id' => '2',
            'blip.trello_key' => 'k', 'blip.trello_token' => 't', 'blip.trello_board' => 'b',
        ]);
        Http::fake([
            'https://discord.com/api/v10/channels/2' => Http::response('', 500),
            'https://discord.com/api/v10/guilds/1/threads/active' => Http::response(['threads' => [['id' => '9', 'name' => 'Бъг', 'parent_id' => '2', 'applied_tags' => ['5']]]]),
            'https://api.trello.com/1/boards/b/lists*' => Http::response([['id' => 'l', 'name' => 'To Do']]),
            'https://api.trello.com/1/cards/*' => Http::response(['id' => 'c']),
            '*' => Http::response([]),
        ]);
        \App\Models\TrelloBugCard::query()->create(['discord_thread_id' => '9', 'trello_card_id' => 'c', 'tags' => ['сайт']]);

        $this->artisan('bugs:trello')->assertFailed();

        $this->assertSame(['сайт'], \App\Models\TrelloBugCard::query()->firstOrFail()->tags);
        Http::assertNotSent(fn ($request): bool => $request->method() === 'PUT');
    }

    public function test_a_slow_discord_does_not_get_the_same_change_twice(): void
    {
        config(['blip.discord_bot_token' => 't', 'blip.discord_guild_id' => '1']);
        $entry = \App\Models\ChangelogEntry::query()->create([
            'title' => 'Нещо', 'body' => 'Текст', 'published_at' => now(), 'discord_channel_id' => '3', 'discord_message_id' => '4',
        ]);
        $status = 500;
        Http::fake(function ($request) use (&$status) {
            return match (true) {
                $request->method() === 'PATCH' => Http::response('', $status),
                $request->method() === 'GET' => Http::response([['id' => '3', 'type' => 0, 'name' => 'changelog']]),
                default => Http::response(['id' => '5']),
            };
        });
        $discord = app(\App\Services\Discord\CityNotifier::class);

        $this->assertFalse($discord->syncChangelog($entry));
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');

        $status = 404;
        $this->assertTrue($discord->syncChangelog($entry));
        $this->assertSame('5', $entry->discord_message_id);
    }

    public function test_an_embed_skips_rows_with_a_list_where_a_text_belongs(): void
    {
        $items = \App\Support\EmbedFeed::standard(['items' => [
            ['id' => ['x'], 'title' => 'А', 'latitude' => 42, 'longitude' => 23],
            ['id' => '1', 'title' => ['Б'], 'latitude' => 42, 'longitude' => 23],
            ['id' => '2', 'title' => 'В', 'summary' => ['г'], 'latitude' => 42, 'longitude' => 23],
        ]]);

        $this->assertCount(1, $items);
        $this->assertSame('В', $items[0]['title']);
        $this->assertSame('', $items[0]['summary']);
    }

    public function test_a_broken_lead_photo_is_refused_before_the_lead_is_saved(): void
    {
        Storage::fake('public');
        // The header says PNG, so the upload passes the first check. The rest is not a picture.
        $broken = UploadedFile::fake()->createWithContent('a.png', "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x10\0\0\0\x10\x08\x02\0\0\0".str_repeat('x', 200));

        $this->actingAs(User::factory()->create())
            ->post('/admin/leads', ['name' => 'Клуб', 'email' => 'a@example.com', 'image' => $broken])
            ->assertSessionHasErrors('image');

        $this->assertSame(0, \App\Models\Lead::query()->count());
    }

    public function test_the_pins_page_finds_cities_typed_in_latin(): void
    {
        $find = array_column(\App\Support\PinPage::directory(), 'find', 'name');

        foreach (['София' => 'sofia', 'Хасково' => 'haskovo', 'Шумен' => 'shumen', 'Варна' => 'varna', 'Русе' => 'ruse', 'Кърджали' => 'kardzhali'] as $city => $typed) {
            $this->assertStringContainsString($typed, $find[$city]);
        }
    }

    public function test_refused_fields_are_explained_in_bulgarian_on_the_live_locale(): void
    {
        // The live server sets both to Bulgarian.
        app()->setLocale('bg');
        app()->setFallbackLocale('bg');

        $messages = [
            $this->getJson('/api/pins?north=95&south=41&east=28&west=22')->assertStatus(422)->json('message'),
            $this->getJson('/api/pins')->assertStatus(422)->json('message'),
            $this->postNote(['duration' => '9y'])->assertStatus(422)->json('message'),
            $this->postNote(['latitude' => 'x'])->assertStatus(422)->json('message'),
        ];

        foreach ($messages as $message) {
            $this->assertStringNotContainsString('validation.', $message);
            $this->assertDoesNotMatchRegularExpression('/[a-z]{3,}/i', $message);
        }

        $file = UploadedFile::fake()->createWithContent('notes.txt', 'не е снимка');
        $this->postNote(['image' => $file])->assertStatus(422)->assertJsonPath('message', 'Файлът трябва да е снимка.');
    }

    private function note(): Pin
    {
        return Pin::query()->create([
            'device_hash' => hash('sha256', (string) Str::uuid()),
            'message' => 'Бележка',
            'latitude' => 42.7,
            'longitude' => 23.3,
            'expires_at' => now()->addHour(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function postNote(array $fields): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['X-Device-Id' => (string) Str::uuid(), 'Accept' => 'application/json'])->post('/api/pins', [
            'message' => 'Бележка', 'latitude' => 42.6977, 'longitude' => 23.3219, 'duration' => '1h', ...$fields,
        ]);
    }
}
