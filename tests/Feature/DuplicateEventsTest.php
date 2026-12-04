<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Pin;
use App\Services\DuplicateEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DuplicateEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_city_name_and_time_leave_one_pin_including_a_triple(): void
    {
        $start = Carbon::parse('2027-03-24 19:00:00', 'Europe/Sofia');
        $first = $this->event('bilet', 'igorrr', 'IGORRR live', $start, 42.70, 23.33);
        $second = $this->event('kupibileti', 'igorrr-kb', '  igorrr   LIVE ', $start->copy()->addSeconds(20), 42.69, 23.32);
        $third = $this->event('eventibg', 'igorrr-eb', 'Igorrr live', $start, 42.698, 23.322);
        $otherCity = $this->event('bilet', 'igorrr-plovdiv', 'IGORRR live', $start, 42.1354, 24.7453);
        $otherTime = $this->event('bilet', 'igorrr-later', 'IGORRR live', $start->copy()->addHour(), 42.70, 23.33);
        $phone = Pin::query()->create([
            'device_hash' => hash('sha256', 'phone'),
            'message' => 'IGORRR live',
            'kind' => Pin::KIND_UPCOMING,
            'latitude' => 42.70,
            'longitude' => 23.33,
            'starts_at' => $start,
            'duration_minutes' => 180,
            'expires_at' => $start->copy()->addHours(3),
        ]);

        $this->artisan('pins:collapse-duplicate-events')
            ->expectsOutputToContain('Kept '.$first->id)
            ->expectsOutputToContain('Hid 2 duplicate pins across 1 event.')
            ->assertSuccessful();

        $this->assertNull($first->fresh()->suppressed_at);
        $this->assertTrue($first->fresh()->expires_at->isFuture());
        $this->assertNotNull($second->fresh()->suppressed_at);
        $this->assertFalse($second->fresh()->expires_at->isFuture());
        $this->assertNotNull($third->fresh()->suppressed_at);
        $this->assertNull($otherCity->fresh()->suppressed_at);
        $this->assertNull($otherTime->fresh()->suppressed_at);
        $this->assertNull($phone->fresh()->suppressed_at);
    }

    public function test_a_placed_pin_with_a_photo_is_the_one_that_stays(): void
    {
        $start = Carbon::parse('2027-06-01 20:00:00', 'Europe/Sofia');
        $plain = $this->event('bilet', 'show', 'Вечер', $start, 42.70, 23.33);
        $photo = $this->event('kupibileti', 'show-photo', 'Вечер', $start, 42.69, 23.32, [
            'image_path' => 'pins/show.jpg',
        ]);
        $placed = $this->event('eventibg', 'show-placed', 'Вечер', $start, 42.698, 23.322, [
            'placed_manually' => true,
        ]);

        $this->artisan('pins:collapse-duplicate-events')->assertSuccessful();

        $this->assertNull($placed->fresh()->suppressed_at);
        $this->assertNotNull($plain->fresh()->suppressed_at);
        $this->assertNotNull($photo->fresh()->suppressed_at);
    }

    public function test_a_hidden_provider_does_not_replace_a_visible_pin(): void
    {
        $start = Carbon::parse('2027-06-02 20:00:00', 'Europe/Sofia');
        $hiddenHash = hash('sha256', 'kostaa-import:aktualnitenovini');
        Device::query()->create([
            'device_hash' => $hiddenHash,
            'label' => 'Актуалните новини',
            'pins_enabled' => false,
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);
        $hidden = $this->event('aktualnitenovini', 'news', 'Концерт', $start, 42.70, 23.33, [
            'device_hash' => $hiddenHash,
            'image_path' => 'pins/news.jpg',
            'placed_manually' => true,
        ]);
        $visible = $this->event('bilet', 'concert', 'Концерт', $start, 42.69, 23.32);

        $keeper = DuplicateEvents::keeper(
            collect([$hidden, $visible]),
            Device::query()->get()->keyBy('device_hash'),
        );

        $this->assertSame($visible->id, $keeper->id);
    }

    public function test_the_job_waits_until_every_import_has_finished(): void
    {
        $start = Carbon::parse('2027-06-03 20:00:00', 'Europe/Sofia');
        $pin = $this->event('bilet', 'one', 'Двубой', $start, 42.70, 23.33);
        $this->event('kupibileti', 'two', 'Двубой', $start, 42.69, 23.32);
        $lock = Cache::lock('pins-import-bilet', 60);
        $this->assertTrue($lock->get());

        try {
            $this->artisan('pins:collapse-duplicate-events')
                ->expectsOutputToContain('still running')
                ->assertSuccessful();
        } finally {
            $lock->release();
        }

        $this->assertNull($pin->fresh()->suppressed_at);
        $this->assertSame(0, Pin::query()->whereNotNull('suppressed_at')->count());
    }

    public function test_collapse_runs_at_eleven_after_the_importers(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'pins:collapse-duplicate-events'));

        $this->assertNotNull($event);
        $this->assertSame('0 11 * * *', $event->expression);
        $this->assertSame('Europe/Sofia', $event->timezone);

        Artisan::call('schedule:list');
        $this->assertStringContainsString('pins:collapse-duplicate-events', Artisan::output());
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function event(
        string $source,
        string $externalId,
        string $message,
        Carbon $start,
        float $latitude,
        float $longitude,
        array $extra = [],
    ): Pin {
        return Pin::query()->create(array_merge([
            'device_hash' => hash('sha256', 'kostaa-import:'.$source),
            'message' => $message,
            'kind' => Pin::KIND_UPCOMING,
            'category' => 'event',
            'latitude' => $latitude,
            'longitude' => $longitude,
            'starts_at' => $start,
            'duration_minutes' => 180,
            'expires_at' => $start->copy()->addHours(3),
            'source' => $source,
            'external_id' => $externalId,
            'source_url' => 'https://example.test/'.$externalId,
        ], $extra));
    }
}
