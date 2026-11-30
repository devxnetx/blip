<?php

namespace Tests\Feature;

use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class VenueMapTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_map_offers_a_switch_for_clubs(): void
    {
        $this->get('/map')
            ->assertOk()
            ->assertSee('id="clubs-toggle" type="button" aria-pressed="true"', false)
            ->assertSee('id="clubs-toggle-phone" type="button" aria-pressed="false"', false)
            ->assertSee('id="clubs-toggle-phone" type="button" aria-pressed="false">Клубове</button>', false)
            ->assertSee('<button class="city-pill" id="open-cities-mobile"', false)
            ->assertSee('id="venue-panel"', false)
            ->assertSee('id="venue-lightbox"', false)
            ->assertSee('id="venue-thumbs"', false)
            ->assertSee('>Клубове<', false)
            ->assertSee('id="venue-copy"', false)
            ->assertSee('id="venue-share"', false)
            ->assertSee('Копирай връзката към клуба', false)
            ->assertSee('>Сподели<', false)
            ->assertDontSee('id="delete-pin"', false)
            ->assertDontSee('id="delete-venue"', false)
            ->assertDontSee('id="open-venue-relocate"', false)
            ->assertDontSee('id="venue-hours"', false)
            ->assertDontSee('id="venue-address"', false)
            ->assertDontSee('id="venue-rating"', false)
            ->assertDontSee('id="venue-links"', false)
            ->assertDontSee('>Oink<', false);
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

        $closed = $this->venue([
            'oink_id' => 23,
            'name' => 'Затворен завинаги',
            'slug' => 'zatvoren',
            'latitude' => 42.43,
            'longitude' => 25.63,
            'operational_status' => ['status' => ['key_name' => 'PERMANENTLY_CLOSED']],
            'hours' => [['dow' => 'MO', 'status' => 'OPEN', 'slots' => [['start_time' => '10:00:00', 'end_time' => '22:00:00']]]],
        ]);
        $this->venue([
            'oink_id' => 24,
            'name' => 'Без часове',
            'slug' => 'bez_chasove',
            'latitude' => 42.427,
            'longitude' => 25.636,
            'hours' => [
                ['dow' => 'MO', 'status' => 'CLOSED', 'slots' => []],
                ['dow' => 'TU', 'status' => 'FULL', 'slots' => []],
            ],
        ]);

        $this->getJson('/api/venues?'.http_build_query([
            'north' => 42.5,
            'south' => 42.3,
            'east' => 25.8,
            'west' => 25.4,
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'venues')
            ->assertJsonMissing(['name' => 'Затворен завинаги'])
            ->assertJsonMissing(['name' => 'Без часове']);

        $this->getJson('/api/venues/'.$closed->id)->assertNotFound();

        $this->get('/map?venue='.$here->id)
            ->assertOk()
            ->assertSee('property="og:title" content="Клуб 7 — Kostaa"', false)
            ->assertSee('Нощен клуб.', false);
    }

    public function test_a_club_says_when_it_opens_and_keeps_one_copy_of_each_photo(): void
    {
        $club = $this->venue([
            'oink_id' => 30,
            'name' => 'Hookah Academy',
            'slug' => 'hookah_academy',
            'latitude' => 42.65,
            'longitude' => 23.34,
            'hours' => [[
                'dow' => 'MO',
                'status' => 'OPEN',
                'slots' => [['start_time' => '10:00:00', 'end_time' => '03:00:00']],
            ]],
            'photos' => [
                'https://cdn.oink.bg/gallery/1/a_medium.webp',
                'https://cdn.oink.bg/gallery/1/a_large.webp',
                'https://cdn.oink.bg/gallery/1/b_large.webp',
            ],
        ]);

        Carbon::setTestNow(Carbon::parse('2026-11-30 08:00:00', 'Europe/Sofia'));
        try {
            $this->assertSame('Отваря след 2 часа', $club->fresh()->openLabel());

            Carbon::setTestNow(Carbon::parse('2026-11-30 12:00:00', 'Europe/Sofia'));
            $this->assertSame('Отворено до 03:00', $club->fresh()->openLabel());

            $this->getJson('/api/venues?'.http_build_query([
                'north' => 42.7,
                'south' => 42.6,
                'east' => 23.4,
                'west' => 23.3,
            ]))
                ->assertOk()
                ->assertJsonPath('venues.0.photo', 'https://cdn.oink.bg/gallery/1/a_medium.webp')
                ->assertJsonPath('venues.0.open', 'Отворено до 03:00');

            $this->getJson('/api/venues/'.$club->id)
                ->assertOk()
                ->assertJsonPath('venue.photos.0', 'https://cdn.oink.bg/gallery/1/a_large.webp')
                ->assertJsonPath('venue.photos.1', 'https://cdn.oink.bg/gallery/1/b_large.webp')
                ->assertJsonCount(2, 'venue.photos');
        } finally {
            Carbon::setTestNow();
        }

        $night = $this->venue([
            'oink_id' => 31,
            'name' => 'Нощен',
            'slug' => 'noshten',
            'hours' => [[
                'dow' => 'FR',
                'status' => 'OPEN',
                'slots' => [['start_time' => '22:00:00', 'end_time' => '05:00:00']],
            ]],
        ]);

        Carbon::setTestNow(Carbon::parse('2026-11-28 01:00:00', 'Europe/Sofia'));
        try {
            $this->assertSame('Отворено до 05:00', $night->fresh()->openLabel());
        } finally {
            Carbon::setTestNow();
        }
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
