<?php

namespace Tests\Feature;

use App\Models\Pin;
use App\Models\Reply;
use App\Models\Report;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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

    public function test_an_admin_deletes_a_pin_and_a_club_from_the_map(): void
    {
        Storage::fake('public');
        $image = 'pins/note.jpg';
        Storage::disk('public')->put($image, 'photo');
        $pin = Pin::query()->create([
            'device_hash' => hash('sha256', 'someone'),
            'message' => 'Концерт на площада',
            'source' => 'eventibg',
            'external_id' => 'koncert',
            'latitude' => 42.426,
            'longitude' => 25.635,
            'image_path' => $image,
            'expires_at' => now()->addHour(),
        ]);
        Reply::query()->create([
            'pin_id' => $pin->id,
            'device_hash' => hash('sha256', 'reply'),
            'message' => 'Идвам',
        ]);
        Report::query()->create([
            'pin_id' => $pin->id,
            'device_hash' => hash('sha256', 'report'),
        ]);
        $club = $this->venue([
            'oink_id' => 30,
            'name' => '042 Bar and Dinner',
            'slug' => '042_bar',
        ]);
        $kept = $this->venue([
            'oink_id' => 31,
            'name' => 'Остава',
            'slug' => 'ostava',
        ]);
        $admin = User::query()->where('name', 'devxnetx')->firstOrFail();

        $this->deleteJson('/admin/pins/'.$pin->id)->assertUnauthorized();
        $this->deleteJson('/admin/venues/'.$club->id)->assertUnauthorized();

        $this->actingAs($admin)
            ->get('/map')
            ->assertOk()
            ->assertSee('id="delete-pin"', false)
            ->assertSee('id="delete-venue"', false)
            ->assertSee('Изтрий пина')
            ->assertSee('Изтрий клуба');

        $this->actingAs($admin)
            ->deleteJson('/admin/pins/'.$pin->id)
            ->assertOk()
            ->assertJson(['deleted' => true]);

        $this->assertNull(Pin::query()->find($pin->id));
        $this->assertSame(0, Reply::query()->count());
        $this->assertSame(0, Report::query()->count());
        Storage::disk('public')->assertMissing($image);

        $this->actingAs($admin)
            ->deleteJson('/admin/venues/'.$club->id)
            ->assertOk()
            ->assertJson(['deleted' => true]);

        $this->assertNull(Venue::query()->find($club->id));
        $this->assertNotNull(Venue::query()->find($kept->id));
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
