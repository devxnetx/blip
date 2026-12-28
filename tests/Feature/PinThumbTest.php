<?php

namespace Tests\Feature;

use App\Models\Pin;
use App\Support\PinPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PinThumbTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
    }

    public function test_an_imported_event_gets_a_small_photo_when_it_is_saved(): void
    {
        Storage::disk('public')->put('pins/poster.jpg', $this->jpeg(1200, 1600));
        $pin = $this->event('pins/poster.jpg');

        $size = getimagesizefromstring((string) Storage::disk('public')->get('thumbs/pins/poster.jpg.webp'));
        $this->assertSame([252, 252], [$size[0], $size[1]]);

        $row = $this->getJson('/api/pins/'.$pin->id)->assertOk()->json('pin');
        $this->assertStringEndsWith('/storage/pins/poster.jpg', $row['image_url']);
        $this->assertMatchesRegularExpression('#/storage/thumbs/pins/poster\.jpg\.webp\?v=\d+$#', $row['thumb_url']);

        $pin->deleteImage();
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_command_fills_gaps_follows_new_photos_and_cleans_up(): void
    {
        $pin = $this->event('pins/late.jpg');
        $this->assertStringEndsWith('/storage/pins/late.jpg', (string) $pin->thumbUrl());

        Storage::disk('public')->put('pins/late.jpg', $this->jpeg(400, 300));
        Storage::disk('public')->put('thumbs/pins/gone.jpg.webp', 'x');
        $this->artisan('pins:make-thumbs')->expectsOutput('Small photos made: 1. Deleted: 1.')->assertSuccessful();
        $this->artisan('pins:make-thumbs')->expectsOutput('Small photos made: 0. Deleted: 0.')->assertSuccessful();
        $this->assertTrue(PinPhoto::hasThumb('pins/late.jpg'));

        touch(Storage::disk('public')->path('pins/late.jpg'), time() + 60);
        $this->artisan('pins:make-thumbs')->expectsOutput('Small photos made: 1. Deleted: 0.')->assertSuccessful();
    }

    public function test_a_broken_photo_keeps_its_own_address(): void
    {
        Storage::disk('public')->put('pins/broken.jpg', 'not a photo');

        $this->assertStringEndsWith('/storage/pins/broken.jpg', (string) $this->event('pins/broken.jpg')->thumbUrl());
    }

    public function test_the_small_photo_of_a_note_is_as_private_as_the_photo(): void
    {
        $created = $this->withHeaders(['X-Device-Id' => '11111111-1111-4111-8111-111111111111'])
            ->post('/api/pins', [
                'message' => 'Бележка',
                'latitude' => 42.4258,
                'longitude' => 25.6345,
                'duration' => '1h',
                'image' => UploadedFile::fake()->image('note.jpg', 900, 600),
            ], ['Accept' => 'application/json'])
            ->assertCreated();
        $id = $created->json('id');

        $this->assertStringEndsWith('/pin-photo/'.$id.'?size=thumb', $created->json('thumb_url'));
        $this->assertSame([], Storage::disk('public')->allFiles());

        $small = $this->get('/pin-photo/'.$id.'?size=thumb')->assertOk()->getContent();
        $this->assertSame(252, getimagesizefromstring($small)[0]);

        Pin::query()->whereKey($id)->update(['suppressed_at' => now()]);
        $this->get('/pin-photo/'.$id.'?size=thumb')->assertNotFound();
    }

    public function test_the_short_map_leaves_the_long_text_for_the_open_pin(): void
    {
        $pin = $this->event(null);
        $box = '/api/pins?north=44.4&south=41&east=29&west=22';

        $this->getJson($box)->assertOk()->assertJsonPath('pins.0.description', 'Дълъг текст');
        $this->getJson($box.'&short=1')->assertOk()->assertJsonMissingPath('pins.0.description');
        $this->getJson('/api/pins/'.$pin->id)->assertOk()->assertJsonPath('pin.description', 'Дълъг текст');
    }

    private function event(?string $path): Pin
    {
        return Pin::query()->create([
            'device_hash' => hash('sha256', 'import'),
            'message' => 'Концерт',
            'description' => 'Дълъг текст',
            'category' => 'other',
            'kind' => Pin::KIND_UPCOMING,
            'latitude' => 42.4258,
            'longitude' => 25.6345,
            'image_path' => $path,
            'starts_at' => now()->addDay(),
            'duration_minutes' => 60,
            'expires_at' => now()->addDays(2),
            'source' => 'test',
            'external_id' => 'one',
        ]);
    }

    private function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }
}
