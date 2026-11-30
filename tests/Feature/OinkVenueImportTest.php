<?php

namespace Tests\Feature;

use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OinkVenueImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_oink_venues_are_stored_and_a_shorter_phone_does_not_replace_a_full_one(): void
    {
        $path = $this->file([[
            'id' => 158508,
            'name' => 'Hookah Academy Bar',
            'slug' => 'hookah_academy_bar',
            'url' => 'https://www.oink.bg/biz/hookah_academy_bar',
            'description' => 'Бар в Студентски град.',
            'rating' => '5.00',
            'reviews' => 1280,
            'categories' => [['type' => 'SUBCATEGORY', 'name' => 'Бар', 'slug' => 'barove']],
            'city' => 'гр. София',
            'district' => 'ж.к. Студентски Град',
            'address' => 'ул. „акад. Николай Стоянов“ 8, София',
            'postal_code' => '1700',
            'latitude' => '42.6512829',
            'longitude' => '23.3439955',
            'hours' => [['dow' => 'MO', 'status' => 'OPEN', 'slots' => [['start_time' => '10:00:00', 'end_time' => '03:00:00']]]],
            'photos' => ['https://cdn.oink.bg/example.jpg'],
            'price_level' => '$$',
            'features' => ['RESTAURANT'],
            'instagram' => 'https://www.instagram.com/hookahacademybarstudentski/',
            'phone' => '087 729 7***',
            'phone_type' => 'MOBILE',
            'phone_visible' => true,
            'claimed' => false,
            'ranking' => ['category_name' => 'Барове', 'rank' => 1],
            'ratings' => [],
        ], [
            'note' => 'missing id',
        ]]);

        $this->artisan('venues:import-oink', ['--file' => $path])
            ->expectsOutput('Venues 1 new, 0 updated, 1 skipped.')
            ->assertSuccessful();

        $venue = Venue::query()->where('oink_id', 158508)->firstOrFail();
        $this->assertSame('Hookah Academy Bar', $venue->name);
        $this->assertSame('гр. София', $venue->city);
        $this->assertSame('42.6512829', $venue->latitude);
        $this->assertSame('23.3439955', $venue->longitude);
        $this->assertSame('087 729 7***', $venue->phone);
        $this->assertSame('Бар', $venue->categories[0]['name']);
        $this->assertSame('https://cdn.oink.bg/example.jpg', $venue->photos[0]);

        Venue::query()->where('oink_id', 158508)->update(['phone' => '0877297705']);

        $this->artisan('venues:import-oink', ['--file' => $path])
            ->expectsOutput('Venues 0 new, 1 updated, 1 skipped.')
            ->assertSuccessful();

        $this->assertSame('0877297705', Venue::query()->where('oink_id', 158508)->value('phone'));

        $this->replace($path, '087 729 7***', '087 729 7705');
        $this->artisan('venues:import-oink', ['--file' => $path])->assertSuccessful();

        $this->assertSame('087 729 7705', Venue::query()->where('oink_id', 158508)->value('phone'));
    }

    public function test_a_permanently_closed_club_is_not_imported(): void
    {
        Venue::query()->create([
            'oink_id' => 77,
            'name' => 'Стар бар',
            'slug' => 'star_bar',
            'url' => 'https://www.oink.bg/biz/star_bar',
            'categories' => [],
            'hours' => [],
            'photos' => [],
            'features' => [],
            'ratings' => [],
        ]);
        $path = $this->file([[
            'id' => 77,
            'name' => 'Стар бар',
            'slug' => 'star_bar',
            'operational_status' => ['status' => ['key_name' => 'PERMANENTLY_CLOSED']],
            'hours' => [['dow' => 'MO', 'status' => 'OPEN', 'slots' => [['start_time' => '18:00:00', 'end_time' => '02:00:00']]]],
        ], [
            'id' => 78,
            'name' => 'Празен график',
            'slug' => 'prazen_grafik',
            'hours' => [
                ['dow' => 'MO', 'status' => 'CLOSED', 'slots' => []],
                ['dow' => 'TU', 'status' => 'CLOSED', 'slots' => []],
            ],
        ], [
            'id' => 79,
            'name' => 'Жив бар',
            'slug' => 'zhiv_bar',
            'hours' => [['dow' => 'FR', 'status' => 'OPEN', 'slots' => [['start_time' => '22:00:00', 'end_time' => '05:00:00']]]],
        ]]);

        $this->artisan('venues:import-oink', ['--file' => $path])
            ->expectsOutput('Venues 1 new, 0 updated, 2 skipped.')
            ->assertSuccessful();

        $this->assertNull(Venue::query()->where('oink_id', 77)->first());
        $this->assertNull(Venue::query()->where('oink_id', 78)->first());
        $this->assertNotNull(Venue::query()->where('oink_id', 79)->first());
    }

    public function test_a_missing_venue_file_fails(): void
    {
        $this->artisan('venues:import-oink', ['--file' => '/tmp/kostaa-missing-venues.json'])
            ->expectsOutput('Venue file was not found.')
            ->assertFailed();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function file(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'oink-venues');
        file_put_contents($path, json_encode($rows, JSON_UNESCAPED_UNICODE));

        return $path;
    }

    private function replace(string $path, string $from, string $to): void
    {
        file_put_contents($path, str_replace($from, $to, (string) file_get_contents($path)));
    }
}
