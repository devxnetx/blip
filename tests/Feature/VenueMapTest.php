<?php

namespace Tests\Feature;

use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VenueMapTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_map_offers_a_switch_for_clubs(): void
    {
        $this->get('/map')
            ->assertOk()
            ->assertSee('id="clubs-toggle"', false)
            ->assertSee('id="clubs-toggle-phone"', false)
            ->assertSee('id="venue-panel"', false)
            ->assertSee('>Клубове<', false);
    }

    public function test_clubs_in_view_are_returned_for_the_map(): void
    {
        $here = $this->venue([
            'oink_id' => 20,
            'name' => 'Клуб 7',
            'slug' => 'klub_7',
            'city' => 'гр. Стара Загора',
            'address' => 'ул. Цар Симеон 1',
            'latitude' => 42.426,
            'longitude' => 25.635,
            'phone' => '088 111 2***',
            'rating' => '4.50',
            'reviews_count' => 3,
            'categories' => [['name' => 'Клуб', 'slug' => 'klubove', 'type' => 'SUBCATEGORY']],
            'hours' => [['dow' => 'FR', 'status' => 'OPEN', 'slots' => [['start_time' => '22:00:00', 'end_time' => '05:00:00']]]],
            'photos' => ['https://cdn.oink.bg/club.jpg'],
            'description' => 'Нощен клуб.',
            'instagram' => 'https://www.instagram.com/klub7/',
        ]);
        $this->venue([
            'oink_id' => 21,
            'name' => 'Далечен бар',
            'slug' => 'dalechen',
            'latitude' => 43.21,
            'longitude' => 27.91,
        ]);
        $this->venue([
            'oink_id' => 22,
            'name' => 'Без точка',
            'slug' => 'bez_tochka',
            'latitude' => null,
            'longitude' => null,
        ]);

        $this->getJson('/api/venues?'.http_build_query([
            'north' => 42.5,
            'south' => 42.3,
            'east' => 25.8,
            'west' => 25.4,
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'venues')
            ->assertJsonPath('venues.0.name', 'Клуб 7')
            ->assertJsonPath('venues.0.category', 'Клуб')
            ->assertJsonMissing(['name' => 'Далечен бар'])
            ->assertJsonMissing(['name' => 'Без точка']);

        $this->getJson('/api/venues/'.$here->id)
            ->assertOk()
            ->assertJsonPath('venue.address', 'ул. Цар Симеон 1')
            ->assertJsonPath('venue.phone', '088 111 2***')
            ->assertJsonPath('venue.photo', 'https://cdn.oink.bg/club.jpg')
            ->assertJsonPath('venue.hours.0.0', 'Петък')
            ->assertJsonPath('venue.hours.0.1', '22:00–05:00')
            ->assertJsonPath('venue.description', 'Нощен клуб.');

        $this->getJson('/api/venues?north=1&south=2&east=10&west=0')
            ->assertStatus(422);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function venue(array $overrides): Venue
    {
        return Venue::query()->create(array_merge([
            'oink_id' => 1,
            'name' => 'Място',
            'slug' => 'miasto',
            'url' => 'https://www.oink.bg/biz/miasto',
            'categories' => [],
            'hours' => [],
            'photos' => [],
            'features' => [],
            'ratings' => [],
        ], $overrides));
    }
}
