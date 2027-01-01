<?php

namespace Tests\Feature;

use App\Models\PinImport;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImportHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_source_that_breaks_is_reported_once_and_then_weekly(): void
    {
        config(['blip.discord_bot_token' => 'token', 'blip.discord_report_channel_id' => '1']);
        Http::fake(['https://discord.com/*' => Http::response([], 200)]);

        PinImport::begin(PinImport::SOURCE_BILET)->complete(['upcoming' => 9]);

        for ($night = 0; $night < 8; $night++) {
            PinImport::begin(PinImport::SOURCE_BILET)->fail([], 'Refused (HTTP 403).');
        }

        Http::assertSentCount(2);
        Http::assertSent(fn ($request): bool => str_contains((string) $request['content'], 'Import failed: Билет. Refused (HTTP 403). Last good run:'));
    }

    public function test_the_admin_sees_a_failing_source_first(): void
    {
        Http::fake();
        PinImport::begin(PinImport::SOURCE_SPORTEN)->complete(['upcoming' => 5]);
        PinImport::begin(PinImport::SOURCE_AKTUALNITENOVINI)->fail([], 'Няма отговор.');

        $this->actingAs(User::factory()->create())->get('/admin/imports')
            ->assertOk()
            ->assertSeeInOrder(['Актуалните новини', 'Не работи', 'Спортен календар', 'Работи']);
    }

    public function test_long_imports_do_not_hold_up_the_minute(): void
    {
        $imports = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'pins:import-'));

        $this->assertCount(6, $imports);
        $imports->each(fn ($event) => $this->assertTrue($event->runInBackground, (string) $event->command));
    }
}
