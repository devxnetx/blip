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
