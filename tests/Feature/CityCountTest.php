<?php

namespace Tests\Feature;

use App\Models\Pin;
use App\Support\PinPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CityCountTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_number_of_a_city_is_the_number_of_events_that_people_see(): void
    {
        foreach (range(1, 60) as $index) {
            $this->event('Събитие '.$index, 42.6977, 23.322, now()->addDays($index % 38 + 1));
        }
        $this->event('След пет месеца', 42.70, 23.33, now()->addMonths(5));
        $this->note('Бележка на площада', 42.6977, 23.3219);
        $this->event('Във Варна', 43.2141, 27.9147, now()->addDays(3));

        $count = collect($this->getJson('/api/cities')->assertOk()->json('cities'))->firstWhere('name', 'София')['count'];
        $map = $this->getJson('/api/pins?north=42.8&south=42.6&east=23.5&west=23.2&short=1')->assertOk()->json('pins');
        $page = PinPage::pinsInCity(PinPage::cityBySlug(PinPage::directory(), 'sofiia'), PinPage::directory());

        $this->assertSame(62, $count);
        $this->assertCount($count, $map);
        $this->assertCount($count, $page);
        $this->get('/pins/sofiia')->assertOk()->assertSee('След пет месеца')->assertSee('62 събития');
    }

    public function test_the_desktop_map_asks_for_events_within_ten_days(): void
    {
        $soon = $this->event('До десет дни', 42.6977, 23.3219, now()->addDays(9));
        $edge = $this->event('Точно на десетия ден', 42.698, 23.322, now()->addDays(10));
        $running = $this->event('Вече върви', 42.6975, 23.3215, now()->subDay());
        $note = $this->note('Бележка сега', 42.6976, 23.3218);
        $later = $this->event('След единадесет дни', 42.699, 23.323, now()->addDays(11));
        $bounds = [
            'north' => 42.8,
            'south' => 42.6,
            'east' => 23.5,
            'west' => 23.2,
            'ahead' => 10,
        ];

        $this->getJson('/api/pins?'.http_build_query($bounds))
            ->assertOk()
            ->assertJsonFragment(['message' => $soon->message])
            ->assertJsonFragment(['message' => $edge->message])
            ->assertJsonFragment(['message' => $running->message])
            ->assertJsonFragment(['message' => $note->message])
            ->assertJsonMissing(['message' => $later->message]);

        unset($bounds['ahead']);

        $this->getJson('/api/pins?'.http_build_query($bounds))
            ->assertOk()
            ->assertJsonFragment(['message' => $later->message]);
    }

    private function event(string $message, float $latitude, float $longitude, \DateTimeInterface $starts): Pin
    {
        return Pin::query()->create([
            'device_hash' => hash('sha256', $message.$latitude.$longitude.$starts->getTimestamp()),
            'message' => $message,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'kind' => Pin::KIND_UPCOMING,
            'starts_at' => $starts,
            'expires_at' => now()->addYear(),
        ]);
    }

    private function note(string $message, float $latitude, float $longitude): Pin
    {
        return Pin::query()->create([
            'device_hash' => hash('sha256', $message),
            'message' => $message,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'expires_at' => now()->addHour(),
        ]);
    }
}
