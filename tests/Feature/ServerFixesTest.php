<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Device;
use App\Models\Lead;
use App\Models\Pin;
use App\Models\User;
use App\Models\Venue;
use App\Services\Discord\CityNotifier;
use App\Services\SportenKalendar\NominatimGeocoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ServerFixesTest extends TestCase
{
    use RefreshDatabase;

    private const BOX = ['north' => 42.8, 'south' => 42.6, 'east' => 23.5, 'west' => 23.2];

    /**
     * @param  array<string, mixed>  $values
     */
    private function pin(array $values = []): Pin
    {
        return Pin::query()->create($values + [
            'device_hash' => hash('sha256', (string) Str::uuid()),
            'message' => 'Концерт на площада',
            'latitude' => 42.7,
            'longitude' => 23.3,
            'expires_at' => now()->addHour(),
        ]);
    }

    public function test_answers_to_lead_emails_go_to_a_real_inbox(): void
    {
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'x'])]);
        config(['services.resend.key' => 'k', 'services.resend.from' => 'Kostaa <hello@contact.kostaa.space>']);
        $lead = Lead::query()->create(['name' => 'Ана', 'email' => 'ana@example.com']);
        $admin = User::factory()->create(['email' => 'boris@admins.kostaa']);
        $send = fn () => $this->actingAs($admin)->post('/admin/leads/send', [
            'bcc' => [$lead->id], 'subject' => 'Събота', 'body' => '<p>Елате.</p>',
        ])->assertRedirect('/admin/leads');

        $send();
        config(['services.resend.reply_to' => 'inbox@example.com']);
        $send();

        $sent = Http::recorded()->map(fn (array $pair) => [$pair[0]['to'], $pair[0]['reply_to']])->all();
        $this->assertSame([
            [['hello@contact.kostaa.space'], 'hello@contact.kostaa.space'],
            [['inbox@example.com'], 'inbox@example.com'],
        ], $sent);
    }

    public function test_a_new_admin_counts_as_staff_right_away(): void
    {
        $this->assertTrue($this->pin()->isAnonymous());

        $admin = User::factory()->create();

        $this->assertTrue($this->pin(['device_hash' => Device::hashForAdmin($admin->id)])->placedByStaff());
    }

    public function test_search_and_login_ignore_the_case_of_cyrillic(): void
    {
        $this->pin();
        $this->pin(['message' => '100% забава']);

        foreach (['концерт', 'КОНЦЕРТ', 'koncert'] as $query) {
            $this->getJson('/api/pins/search?'.http_build_query(['q' => $query]))
                ->assertOk()->assertJsonCount(1, 'pins');
        }
        $this->getJson('/api/pins/search?'.http_build_query(['q' => '%']))->assertOk()->assertJsonCount(1, 'pins');

        User::factory()->create(['name' => 'Борис', 'password' => 'secret-pass']);
        $this->post('/admin/login', ['name' => 'борис', 'password' => 'secret-pass'])->assertRedirect(route('admin.devices'));
        $this->assertAuthenticated();
    }

    public function test_a_suppressed_pin_is_not_on_the_map(): void
    {
        $pin = $this->pin(['suppressed_at' => now()]);

        $this->getJson('/api/pins?'.http_build_query(self::BOX))->assertOk()->assertJsonCount(0, 'pins');
        $this->assertFalse($pin->isPublic());
    }

    public function test_api_keys_record_their_use_at_most_every_five_minutes(): void
    {
        [$key, $plain] = ApiKey::issue('Партньор');
        $call = fn () => $this->withToken($plain)->getJson('/api/v1/events')->assertOk();

        $call();
        $first = $key->fresh()->last_used_at;
        $this->assertNotNull($first);
        $this->travel(2)->minutes();
        $call();
        $this->assertTrue($first->equalTo($key->fresh()->last_used_at));
        $this->travel(4)->minutes();
        $call();
        $this->assertTrue($key->fresh()->last_used_at->gt($first));
    }

    public function test_the_discord_channel_list_is_remembered(): void
    {
        config(['blip.discord_bot_token' => 't', 'blip.discord_guild_id' => '1']);
        Http::fake([
            '*/guilds/1/channels' => Http::response([['id' => '7', 'type' => 0, 'name' => 'софия']]),
            '*' => Http::response(['id' => '9']),
        ]);

        $this->assertTrue((new CityNotifier)->announcePin($this->pin()));
        $this->assertTrue((new CityNotifier)->announcePin($this->pin()));

        $this->assertCount(1, Http::recorded(fn ($request) => str_ends_with($request->url(), '/channels')));
    }

    public function test_a_timeout_does_not_mark_an_address_as_missing(): void
    {
        config(['blip.nominatim_pause_ms' => 0]);
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;

            return $calls === 1 ? Http::response([]) : Http::failedConnection();
        });

        $this->assertNull((new NominatimGeocoder)->locate('ул. Граф Игнатиев 5, София', 'Зала Арена'));
        $this->assertGreaterThan(1, $calls);
        $before = $calls;
        (new NominatimGeocoder)->locate('ул. Граф Игнатиев 5, София', 'Зала Арена');
        $this->assertGreaterThan($before, $calls);
    }

    public function test_a_place_open_once_a_week_says_when_it_opens_next(): void
    {
        $venue = new Venue;
        $venue->hours = [['dow' => 'SA', 'slots' => [['start_time' => '10:00:00', 'end_time' => '14:00:00']]]];

        $this->assertSame(
            'Отваря в събота в 10:00',
            $venue->openLabel(Carbon::parse('2026-12-26 15:00', 'Europe/Sofia')),
        );
    }
}
