<?php

namespace Tests\Feature;

use App\Models\CrashReport;
use App\Models\Pin;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportFeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'blip.discord_bot_token' => 'bot-token',
            'blip.discord_report_channel_id' => '1577244794885767208',
        ]);

        Http::fake([
            'https://discord.com/api/v10/channels/1577244794885767208/messages' => Http::response(['id' => 'msg-1']),
        ]);
    }

    public function test_a_pin_report_is_stored_and_sent_with_a_map_link(): void
    {
        $pin = $this->pin((string) Str::uuid(), 'Lost keys');
        $viewer = (string) Str::uuid();

        $this->withHeader('X-Device-Id', $viewer)
            ->postJson('/api/pins/'.$pin->id.'/report', ['reason' => 'abusive'])
            ->assertOk()
            ->assertJsonPath('reported', true);

        $this->assertSame('abusive', Report::query()->firstOrFail()->reason);

        Http::assertSent(function ($request) use ($pin): bool {
            return ($request['content'] ?? null) === 'User reported abusive pin [#'.$pin->id.'](https://kostaa.space/map?pin='.$pin->id.')';
        });

        $this->withHeader('X-Device-Id', $viewer)
            ->postJson('/api/pins/'.$pin->id.'/report', ['reason' => 'offensive'])
            ->assertOk();

        $posts = collect(Http::recorded())->filter(
            fn ($pair) => str_contains($pair[0]->url(), '/messages')
        );
        $this->assertCount(1, $posts);
        $this->assertSame('abusive', Report::query()->firstOrFail()->reason);
    }

    public function test_an_imported_pin_report_is_sent_to_discord(): void
    {
        $pin = Pin::query()->create([
            'device_hash' => hash('sha256', 'kostaa-import:eventibg'),
            'message' => 'Събор',
            'source' => 'eventibg',
            'external_id' => 'sabor',
            'latitude' => 42.7,
            'longitude' => 23.3,
            'expires_at' => now()->addHour(),
        ]);

        $this->withHeader('X-Device-Id', (string) Str::uuid())
            ->postJson('/api/pins/'.$pin->id.'/report', ['reason' => 'wrong_location'])
            ->assertOk()
            ->assertJsonPath('reported', true)
            ->assertJsonPath('deleted', false);

        Http::assertSent(function ($request) use ($pin): bool {
            return ($request['content'] ?? null) === 'User reported wrong location pin [#'.$pin->id.'](https://kostaa.space/map?pin='.$pin->id.')';
        });
    }

    public function test_a_report_needs_a_known_reason(): void
    {
        $pin = $this->pin((string) Str::uuid(), 'Lost keys');

        $this->withHeader('X-Device-Id', (string) Str::uuid())
            ->postJson('/api/pins/'.$pin->id.'/report', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->assertSame(0, Report::query()->count());
        Http::assertNothingSent();

        $this->withHeader('X-Device-Id', (string) Str::uuid())
            ->postJson('/api/pins/'.$pin->id.'/report', ['reason' => 'wrong_info'])
            ->assertOk()
            ->assertJsonPath('reported', true)
            ->assertJsonPath('deleted', false);

        $this->assertSame('wrong_info', Report::query()->firstOrFail()->reason);
        Http::assertSent(function ($request) use ($pin): bool {
            return ($request['content'] ?? null) === 'User reported wrong info pin [#'.$pin->id.'](https://kostaa.space/map?pin='.$pin->id.')';
        });
    }

    public function test_a_blank_report_channel_still_posts_in_the_reports_room(): void
    {
        config(['blip.discord_report_channel_id' => '']);

        $pin = $this->pin((string) Str::uuid(), 'Lost keys');

        $this->withHeader('X-Device-Id', (string) Str::uuid())
            ->postJson('/api/pins/'.$pin->id.'/report', ['reason' => 'duplicate'])
            ->assertOk();

        Http::assertSent(function ($request) use ($pin): bool {
            return $request->url() === 'https://discord.com/api/v10/channels/1577244794885767208/messages'
                && ($request['content'] ?? null) === 'User reported duplicate pin [#'.$pin->id.'](https://kostaa.space/map?pin='.$pin->id.')';
        });
    }

    public function test_blocking_a_device_hides_its_pins_from_that_viewer(): void
    {
        $author = (string) Str::uuid();
        $first = $this->pin($author, 'First note');
        $second = $this->pin($author, 'Second note');
        $other = $this->pin((string) Str::uuid(), 'Someone else');
        $viewer = (string) Str::uuid();

        $this->withHeader('X-Device-Id', $viewer)
            ->postJson('/api/pins/'.$first->id.'/block')
            ->assertOk()
            ->assertJsonPath('blocked', true);

        $bounds = [
            'north' => 43,
            'south' => 42,
            'east' => 24,
            'west' => 23,
        ];

        $this->withHeader('X-Device-Id', $viewer)
            ->getJson('/api/pins?'.http_build_query($bounds))
            ->assertOk()
            ->assertJsonCount(1, 'pins')
            ->assertJsonPath('pins.0.id', $other->id);

        $this->withHeader('X-Device-Id', $viewer)
            ->getJson('/api/pins/'.$second->id)
            ->assertNotFound();

        $this->withHeader('X-Device-Id', $author)
            ->getJson('/api/pins?'.http_build_query($bounds))
            ->assertOk()
            ->assertJsonCount(3, 'pins');

        $this->withHeader('X-Device-Id', $author)
            ->postJson('/api/pins/'.$first->id.'/block')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('block');
    }

    public function test_an_app_crash_is_stored_and_posted(): void
    {
        $device = (string) Str::uuid();

        $this->withHeader('X-Device-Id', $device)
            ->postJson('/api/crashes', [
                'message' => 'Map failed to mount',
                'stack' => 'MapScreen.js:10',
                'platform' => 'ios',
                'fatal' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('stored', true);

        $crash = CrashReport::query()->firstOrFail();
        $this->assertSame('Map failed to mount', $crash->message);
        $this->assertSame('ios', $crash->platform);
        $this->assertTrue($crash->fatal);
        $this->assertSame(hash('sha256', $device), $crash->device_hash);

        Http::assertSent(function ($request): bool {
            return ($request['content'] ?? null) === 'App crashed: Map failed to mount';
        });
    }

    public function test_admin_lists_crashes_and_pin_reports(): void
    {
        $this->get('/admin/reports')->assertRedirect('/admin/login');

        $pin = $this->pin((string) Str::uuid(), 'Lost keys');
        $this->withHeader('X-Device-Id', (string) Str::uuid())
            ->postJson('/api/pins/'.$pin->id.'/report', ['reason' => 'wrong_location'])
            ->assertOk();
        $this->postJson('/api/crashes', [
            'message' => 'Map failed to mount',
            'platform' => 'android',
        ])->assertCreated();

        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get('/admin/reports')
            ->assertOk()
            ->assertSee('Сривове')
            ->assertSee('Map failed to mount')
            ->assertSee('Грешно място')
            ->assertSee('#'.$pin->id)
            ->assertSee('Lost keys');
    }

    public function test_the_map_offers_the_report_reasons(): void
    {
        $this->get('/map')
            ->assertOk()
            ->assertSee('Дубликат')
            ->assertSee('Обидно')
            ->assertSee('Злоупотреба')
            ->assertSee('Грешно място')
            ->assertSee('Грешна информация')
            ->assertSee('id="report-notice"', false)
            ->assertSee('Докладът е изпратен.');
    }

    private function pin(string $device, string $message): Pin
    {
        return Pin::query()->create([
            'device_hash' => hash('sha256', $device),
            'message' => $message,
            'latitude' => 42.7,
            'longitude' => 23.3,
            'expires_at' => now()->addHour(),
        ]);
    }
}
