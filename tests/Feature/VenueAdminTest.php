<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VenueAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_open_the_club_list(): void
    {
        $this->get('/admin/venues')->assertRedirect('/admin/login');
    }

    public function test_an_admin_can_search_clubs_and_open_one(): void
    {
        $sofia = $this->venue([
            'oink_id' => 10,
            'name' => 'Hookah Academy',
            'slug' => 'hookah_academy',
            'city' => 'гр. София',
            'address' => 'ул. Стоянов 8, София',
            'phone' => '087 729 7***',
            'rating' => '5.00',
            'reviews_count' => 12,
            'categories' => [['type' => 'SUBCATEGORY', 'name' => 'Бар', 'slug' => 'barove']],
            'hours' => [['dow' => 'MO', 'status' => 'OPEN', 'slots' => [['start_time' => '10:00:00', 'end_time' => '03:00:00']]]],
            'photos' => ['https://cdn.oink.bg/example.jpg'],
            'description' => 'Бар в Студентски град.',
        ]);
        $this->venue([
            'oink_id' => 11,
            'name' => 'Клуб 7',
            'slug' => 'klub_7',
            'city' => 'гр. Стара Загора',
            'address' => 'ул. Цар Симеон, Стара Загора',
        ]);

        $admin = User::query()->where('name', 'devxnetx')->firstOrFail();

        $this->actingAs($admin)
            ->get('/admin/venues')
            ->assertOk()
            ->assertSee('Клубове')
            ->assertSee('Hookah Academy')
            ->assertSee('Клуб 7')
            ->assertSee('087 729 7***');

        $this->actingAs($admin)
            ->get('/admin/venues?city='.urlencode('гр. София'))
            ->assertOk()
            ->assertSee('Hookah Academy')
            ->assertDontSee('Клуб 7');

        $this->actingAs($admin)
            ->get('/admin/venues?q=Hookah')
            ->assertOk()
            ->assertSee('Hookah Academy')
            ->assertDontSee('Клуб 7');

        $this->actingAs($admin)
            ->get('/admin/venues/'.$sofia->id)
            ->assertOk()
            ->assertSee('ул. Стоянов 8, София')
            ->assertSee('Понеделник')
            ->assertSee('10:00–03:00')
            ->assertSee('Бар в Студентски град.')
            ->assertSee('https://cdn.oink.bg/example.jpg', false)
            ->assertSee('Бар');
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
