<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Pin;
use App\Models\Reply;
use App\Models\Setting;
use App\Models\User;
use App\Support\LinkPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PinTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_leads_with_events(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Какво има в твоя град тази седмица?')
            ->assertSee('В приложението можеш да оставиш и кратка бележка', false)
            ->assertSee('Избери град')
            ->assertDontSee('class="next"', false)
            ->assertSee('"@type":"WebSite"', false)
            ->assertDontSee('App Store')
            ->assertDontSee('Google Play')
            ->assertDontSee('Expo', false)
            ->assertDontSee('APK', false)
            ->assertDontSee('exp://', false)
            ->assertDontSee('https://expo.dev', false)
            ->assertDontSee('exp://u.expo.dev/update/01a1e4d4-a46f-7bac-9b48-48946b24bd2e', false)
            ->assertDontSee('https://apps.apple.com', false)
            ->assertDontSee('https://play.google.com/store', false)
            ->assertSee('Събития')
            ->assertSee('href="'.route('pins').'"', false)
            ->assertSee('class="discord-link"', false)
            ->assertSee('aria-label="Discord"', false)
            ->assertDontSee('>Discord<', false)
            ->assertSee('https://discord.com/channels/1574875809603133562', false)
            ->assertSeeInOrder(['class="discord-link"', 'class="pins-link"', 'class="view-map"', 'class="legal-links"'], false)
            ->assertSee('Поверителност')
            ->assertSee('Условия за ползване')
            ->assertSee('href="'.route('privacy').'"', false)
            ->assertSee('href="'.route('terms').'"', false)
            ->assertDontSee('За нас')
            ->assertSee('Виж картата')
            ->assertSee('id="rain"', false)
            ->assertSee('бул. Цар Симеон Велики', false)
            ->assertSee('ул. Генерал Столетов', false)
            ->assertSee('бул. Руски', false)
            ->assertSee('ул. Св. Княз Борис', false)
            ->assertSee('class="hero-pin"', false)
            ->assertSee('/map?pin=', false)
            ->assertDontSee('Последни')
            ->assertSee('https://cloud.umami.is/script.js', false)
            ->assertSee('data-website-id="a81300d6-170d-49e8-9456-6d8a9797887e"', false)
            ->assertDontSee('Снимката не е задължителна')
            ->assertDontSee('Когато времето свърши');

        $this->get(route('privacy'))
            ->assertOk()
            ->assertSee('Поверителност')
            ->assertSee('Комисията за защита на личните данни')
            ->assertSee('да я следва докато е отворена')
            ->assertSee('остава само картината')
            ->assertSee('cloud.umami.is', false)
            ->assertSee('https://cloud.umami.is/script.js', false);

        $this->get(route('terms'))
            ->assertOk()
            ->assertSee('Условия за ползване')
            ->assertSee('не е за деца под 14 години')
            ->assertSee('по законите на България');
    }

    public function test_the_latest_feed_is_the_fifteen_newest_pins_from_any_city(): void
    {
        $older = Pin::query()->create([
            'device_hash' => hash('sha256', 'older'),
            'message' => 'Older city note',
            'category' => 'lost',
            'latitude' => 42.6977,
            'longitude' => 23.3219,
            'expires_at' => now()->addHour(),
        ]);
        $older->forceFill(['created_at' => now()->subHours(2)])->save();

        $newer = Pin::query()->create([
            'device_hash' => hash('sha256', 'newer'),
            'message' => 'Newer city note',
            'category' => 'seeking',
            'latitude' => 43.2141,
            'longitude' => 27.9147,
            'expires_at' => now()->addHour(),
        ]);

        Reply::query()->create([
            'pin_id' => $newer->id,
            'device_hash' => hash('sha256', 'someone'),
            'message' => 'secret reply text',
            'author_only' => false,
        ]);

        Pin::query()->create([
            'device_hash' => hash('sha256', 'gone'),
            'message' => 'Expired city note',
            'latitude' => 42.4258,
            'longitude' => 25.6345,
            'expires_at' => now()->subMinute(),
        ]);

        foreach (range(1, 14) as $n) {
            $extra = Pin::query()->create([
                'device_hash' => hash('sha256', 'extra-'.$n),
                'message' => 'Extra '.$n,
                'latitude' => 42.1,
                'longitude' => 24.7,
                'expires_at' => now()->addHour(),
            ]);
            $extra->forceFill(['created_at' => now()->subMinutes($n)])->save();
        }

        $this->getJson('/api/pins/latest')
            ->assertOk()
            ->assertJsonCount(15, 'pins')
            ->assertJsonPath('pins.0.message', 'Newer city note')
            ->assertJsonPath('pins.1.message', 'Extra 1')
            ->assertJsonMissing(['message' => 'Older city note'])
            ->assertJsonMissing(['message' => 'Expired city note'])
            ->assertJsonMissing(['message' => 'secret reply text']);

        $this->getJson('/api/pins/latest?limit=40')
            ->assertOk()
            ->assertJsonCount(16, 'pins')
            ->assertJsonFragment(['message' => 'Older city note']);
    }

    public function test_the_changelog_page_has_the_site_nav(): void
    {
        $this->get('/changelog')
            ->assertOk()
            ->assertSee('Новото в Kostaa')
            ->assertSee('Как работи')
            ->assertSee('Контакт')
            ->assertSee('Събития')
            ->assertSee('Карта')
            ->assertSee('Медиа')
            ->assertSee('Карта за твоя сайт')
            ->assertDontSee('Подкрепи ни')
            ->assertDontSee('href="'.route('karta').'"', false)
            ->assertSee('class="site-nav"', false)
            ->assertSee('class="discord-link"', false)
            ->assertSee('https://discord.com/channels/1574875809603133562', false)
            ->assertSee('id="theme-switch"', false)
            ->assertSee('Тъмен режим', false)
            ->assertSee("getItem('kostaa-theme') === 'light'", false)
            ->assertSee('--solid: #ffffff', false)
            ->assertDontSee('fonts.googleapis.com', false);
    }

    public function test_the_desktop_map_views_pins_without_a_way_to_add_one(): void
    {
        $this->get('/map')
            ->assertOk()
            ->assertSee('Изпрати отговор')
            ->assertSee('Видимо само за автора на пина')
            ->assertSee('Докладвай')
            ->assertSee('Копирай адреса')
            ->assertSee('id="report-modal"', false)
            ->assertDontSee('id="report-reasons"', false)
            ->assertSee('Сподели')
            ->assertDontSee('Пин тук')
            ->assertDontSee('Пусни пин')
            ->assertDontSee('Забрани устройството')
            ->assertDontSee('id="delete-pin"', false)
            ->assertDontSee('id="delete-venue"', false)
            ->assertDontSee('Изтрий пина')
            ->assertDontSee('Изтрий клуба')
            ->assertDontSee('id="open-relocate"', false)
            ->assertDontSee('id="open-venue-relocate"', false)
            ->assertDontSee('id="relocate"', false)
            ->assertDontSee('Избери на картата')
            ->assertDontSee('Без място')
            ->assertDontSee('Предстоящо')
            ->assertDontSee('id="open-unassigned"', false)
            ->assertDontSee('id="unassigned"', false)
            ->assertDontSee('id="admin-cog"', false)
            ->assertDontSee('Устройства')
            ->assertSee('class="map-top"', false)
            ->assertSee('id="days"', false)
            ->assertDontSee('id="period-today"', false)
            ->assertSee('Тия дни')
            ->assertSee('data-when="all" class="on" aria-pressed="true">Всички</button>', false)
            ->assertSee('data-when="weekend"', false)
            ->assertDontSee('KOSTAA_FEED', false)
            ->assertSee('id="open-list"', false)
            ->assertSee('id="open-cities-mobile"', false)
            ->assertSee('id="sheet-scrim"', false)
            ->assertSee('.map-top {', false)
            ->assertSee('id="browse"', false)
            ->assertSee('class="phone-bar"', false)
            ->assertSeeInOrder(['map-style.js', 'map-pins.js', 'clusters.js', 'map-cards.js', 'sheet.js', 'map-browse.js', '/map.js'], false)
            ->assertDontSee('id="install"', false)
            ->assertDontSee('Expo за iPhone', false)
            ->assertDontSee('APK за Android', false)
            ->assertSee('id="open-search"', false)
            ->assertSee('id="pin-search"', false)
            ->assertDontSee('id="pin-electric"', false)
            ->assertDontSee('class="electric"', false)
            ->assertSee('Търси събитие', false)
            ->assertSee('id="tour"', false)
            ->assertSee('id="tour-next"', false)
            ->assertSee('Напред', false)
            ->assertSee('property="og:title"', false)
            ->assertSee('name="twitter:card"', false)
            ->assertSee('summary_large_image', false)
            ->assertSee('/brand/banner-og.png', false);
    }

    public function test_a_pin_link_carries_a_preview_for_chat_apps(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('pins/card.jpg', 'photo');

        $withPhoto = Pin::query()->create([
            'device_hash' => hash('sha256', 'preview'),
            'message' => 'Концерт на площада',
            'description' => 'Голям концерт в центъра.',
            'source' => 'eventibg',
            'latitude' => 42.6977,
            'longitude' => 23.3219,
            'image_path' => 'pins/card.jpg',
            'expires_at' => now()->addHour(),
        ]);
        $plain = Pin::query()->create([
            'device_hash' => hash('sha256', 'plain-preview'),
            'message' => 'Бележка без снимка',
            'latitude' => 42.15,
            'longitude' => 24.75,
            'expires_at' => now()->addHour(),
        ]);
        $hidden = Pin::query()->create([
            'device_hash' => hash('sha256', 'hidden-preview'),
            'message' => 'Скрит пин',
            'latitude' => 42.5,
            'longitude' => 27.4,
            'expires_at' => now()->addHour(),
            'suppressed_at' => now(),
        ]);

        $this->get('/map?pin='.$withPhoto->id)
            ->assertOk()
            ->assertSee('Концерт на площада — Kostaa', false)
            ->assertSee('Голям концерт в центъра.', false)
            ->assertSee('/storage/pins/card.jpg', false)
            ->assertSee('content="image/jpeg"', false)
            ->assertSee('rel="canonical" href="'.url((string) \App\Support\PinPage::path($withPhoto)).'"', false)
            ->assertDontSee(LinkPreview::FALLBACK_DESCRIPTION, false)
            ->assertDontSee('name="robots"', false);

        $this->get('/map?pin='.$plain->id)
            ->assertOk()
            ->assertSee('Бележка без снимка — Kostaa', false)
            ->assertSee('name="twitter:card"', false)
            ->assertSee('name="robots" content="noindex"', false)
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee(LinkPreview::FALLBACK_DESCRIPTION, false)
            ->assertSee('/brand/banner-og.png', false)
            ->assertSee('content="image/png"', false);

        $this->get('/map?pin='.$hidden->id)
            ->assertOk()
            ->assertDontSee('name="robots"', false)
            ->assertDontSee('Скрит пин', false)
            ->assertSee('Карта на събитията в България — Kostaa', false);

        $this->get('/map?pin=999999')
            ->assertOk()
            ->assertSee('https://cloud.umami.is/script.js', false);

        $this->get('/')
            ->assertOk()
            ->assertSee('property="og:image"', false)
            ->assertSee('/brand/banner-og.png', false)
            ->assertSee('Kostaa — какво има в твоя град тази седмица', false);
    }

    public function test_an_expired_pin_keeps_its_note_and_drops_the_photo_on_the_schedule(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('pins/old.jpg', 'photo');

        Pin::query()->create([
            'device_hash' => hash('sha256', (string) Str::uuid()),
            'message' => 'Gone',
            'latitude' => 42.7,
            'longitude' => 23.3,
            'image_path' => 'pins/old.jpg',
            'expires_at' => now()->subMinute(),
        ]);

        $this->getJson('/api/pins?'.http_build_query([
            'north' => 42.8,
            'south' => 42.6,
            'east' => 23.5,
            'west' => 23.2,
        ]))
            ->assertOk()
            ->assertJsonCount(0, 'pins');

        Storage::disk('public')->assertExists('pins/old.jpg');
        $this->artisan('pins:prune-photos')->assertSuccessful();
        Storage::disk('public')->assertMissing('pins/old.jpg');
        $this->assertSame(1, Pin::query()->count());
        $this->assertNull(Pin::query()->first()->image_path);
    }

    public function test_a_pin_shows_inside_the_map_bounds_until_it_expires(): void
    {
        $device = (string) Str::uuid();

        $created = $this->withHeader('X-Device-Id', $device)->post('/api/pins', [
            'message' => '  Lost keys here  ',
            'latitude' => 42.6977,
            'longitude' => 23.3219,
            'duration' => '1h',
        ]);

        $created->assertCreated()
            ->assertJsonPath('message', 'Lost keys here')
            ->assertJsonPath('mine', true)
            ->assertJsonPath('kind', 'normal')
            ->assertJsonPath('starts_at', null)
            ->assertJsonPath('image_url', null);

        $this->withHeader('X-Device-Id', $device)->getJson('/api/pins?'.http_build_query([
            'north' => 42.8,
            'south' => 42.6,
            'east' => 23.5,
            'west' => 23.2,
        ]))
            ->assertOk()
            ->assertJsonPath('pins.0.message', 'Lost keys here')
            ->assertJsonPath('pins.0.mine', true);

        $this->travel(2)->hours();

        $this->getJson('/api/pins?'.http_build_query([
            'north' => 42.8,
            'south' => 42.6,
            'east' => 23.5,
            'west' => 23.2,
        ]))
            ->assertOk()
            ->assertJsonCount(0, 'pins');
    }

    public function test_a_photo_is_optional_and_only_the_author_can_remove_the_pin(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $device = (string) Str::uuid();

        $created = $this->withHeader('X-Device-Id', $device)->post('/api/pins', [
            'message' => 'Park bench',
            'latitude' => 42.7,
            'longitude' => 23.3,
            'duration' => '5m',
            'image' => UploadedFile::fake()->image('bench.jpg'),
        ]);

        $created->assertCreated();
        $id = $created->json('id');
        $this->assertNotNull($created->json('image_url'));
        $path = Pin::query()->findOrFail($id)->image_path;
        $this->assertIsString($path);
        $this->assertStringStartsWith('notes/', $path);
        Storage::disk('local')->assertExists('pin-photos/'.substr($path, strlen('notes/')));
        $this->assertStringContainsString('/pin-photo/'.$id, (string) $created->json('image_url'));

        $this->withHeader('X-Device-Id', (string) Str::uuid())
            ->deleteJson('/api/pins/'.$id)
            ->assertNotFound();

        $this->withHeader('X-Device-Id', $device)
            ->deleteJson('/api/pins/'.$id)
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertNull(Pin::query()->find($id));
        Storage::disk('local')->assertMissing('pin-photos/'.substr($path, strlen('notes/')));
    }

    public function test_the_landing_page_shows_cities_and_the_next_events_of_the_week(): void
    {
        $pin = fn (string $title, $starts, array $more = []): Pin => Pin::query()->create([
            'device_hash' => hash('sha256', $title),
            'source' => 'bilet',
            'external_id' => $title,
            'message' => $title,
            'image_path' => 'pins/'.md5($title).'.jpg',
            'latitude' => 42.1354,
            'longitude' => 24.7453,
            'kind' => Pin::KIND_UPCOMING,
            'starts_at' => $starts,
            'expires_at' => $starts->copy()->addHours(3),
            ...$more,
        ]);
        $pin('Концерт в клуба', now()->addDay());
        $pin('Далечен фестивал', now()->addDays(20));
        $pin('Среща у нас', now()->addHours(5), ['source' => null, 'external_id' => null]);

        $this->get('/')
            ->assertOk()
            ->assertSee('href="'.route('pins.city', 'plovdiv').'"', false)
            ->assertSee('Още градове')
            ->assertDontSee('href="'.route('pins.city', 'sofiia').'"', false)
            ->assertSee('Концерт в клуба')
            ->assertDontSee('Далечен фестивал')
            ->assertDontSee('Среща у нас');
    }

    public function test_a_store_badge_appears_once_its_listing_exists(): void
    {
        config(['blip.app_store_url' => 'https://apps.apple.com/bg/app/kostaa/id1']);

        $this->get('/')
            ->assertOk()
            ->assertSee('https://apps.apple.com/bg/app/kostaa/id1', false)
            ->assertDontSee('Google Play');
    }

    public function test_the_map_returns_more_than_two_hundred_pins(): void
    {
        for ($i = 0; $i < 230; $i++) {
            Pin::query()->create([
                'device_hash' => hash('sha256', 'kostaa-import:bilet'),
                'message' => 'Събитие '.$i,
                'source' => 'bilet',
                'external_id' => 'wide-'.$i,
                'latitude' => 42.7,
                'longitude' => 23.3,
                'expires_at' => now()->addHour(),
            ]);
        }

        $this->getJson('/api/pins?north=44&south=41&east=29&west=22')
            ->assertOk()
            ->assertJsonCount(230, 'pins');
    }

    public function test_a_hidden_or_expired_note_photo_is_not_public(): void
    {
        Storage::fake('local');
        $created = $this->withHeader('X-Device-Id', (string) Str::uuid())->post('/api/pins', [
            'message' => 'Снимка',
            'latitude' => 42.7,
            'longitude' => 23.3,
            'duration' => '1h',
            'image' => UploadedFile::fake()->image('note.jpg'),
        ])->assertCreated();
        $id = $created->json('id');

        $this->get('/pin-photo/'.$id)->assertOk();

        Pin::query()->whereKey($id)->update(['suppressed_at' => now()]);
        $this->get('/pin-photo/'.$id)->assertNotFound();

        Pin::query()->whereKey($id)->update(['suppressed_at' => null, 'expires_at' => now()->subMinute()]);
        $this->get('/pin-photo/'.$id)->assertNotFound();
    }

    public function test_an_uploaded_photo_loses_its_location_data(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $created = $this->withHeader('X-Device-Id', (string) Str::uuid())->post('/api/pins', [
            'message' => 'Bench with a photo',
            'latitude' => 42.7,
            'longitude' => 23.3,
            'duration' => '1h',
            'image' => UploadedFile::fake()->createWithContent('bench.jpg', $this->jpegWithGps()),
        ]);

        $created->assertCreated();
        $id = $created->json('id');
        $path = Pin::query()->findOrFail($id)->image_path;
        $stored = Storage::disk('local')->get('pin-photos/'.substr((string) $path, strlen('notes/')));
        $this->assertIsString($stored);
        $this->assertStringStartsWith("\xFF\xD8", $stored);
        $this->assertStringNotContainsString('GPSLatitude', $stored);
        $this->assertStringNotContainsString('Exif', $stored);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->get('/pin-photo/'.$id)
            ->assertOk()
            ->assertHeader('content-type', 'image/jpeg')
            ->assertHeader('X-Robots-Tag', 'noindex');
    }

    public function test_existing_anonymous_photos_move_off_the_public_disk(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Storage::disk('public')->put('pins/old-note.jpg', $this->jpegWithGps());
        Storage::disk('public')->put('pins/event.jpg', $this->jpegWithGps());
        $admin = User::factory()->create();

        $note = Pin::query()->create([
            'device_hash' => hash('sha256', 'phone'),
            'message' => 'Лична снимка',
            'latitude' => 42.7,
            'longitude' => 23.3,
            'image_path' => 'pins/old-note.jpg',
            'expires_at' => now()->addHour(),
        ]);
        $staff = Pin::query()->create([
            'device_hash' => Device::hashForAdmin($admin->id),
            'message' => 'От екипа',
            'latitude' => 42.71,
            'longitude' => 23.31,
            'image_path' => 'pins/event.jpg',
            'expires_at' => now()->addHour(),
        ]);

        $this->artisan('pins:strip-photo-locations')->assertSuccessful();

        $note->refresh();
        $staff->refresh();
        $this->assertStringStartsWith('notes/', (string) $note->image_path);
        $stored = Storage::disk('local')->get('pin-photos/'.substr((string) $note->image_path, strlen('notes/')));
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('GPSLatitude', $stored);
        Storage::disk('public')->assertMissing('pins/old-note.jpg');
        $this->assertSame('pins/event.jpg', $staff->image_path);
        Storage::disk('public')->assertExists('pins/event.jpg');
        $this->assertFalse($staff->isAnonymous());
        $this->assertTrue($note->isAnonymous());
    }

    private function jpegWithGps(): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagejpeg($image, null, 80);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);
        $payload = "Exif\0\0GPSLatitude42.1";
        $segment = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
    }

    public function test_the_same_person_cannot_pin_the_same_spot_twice(): void
    {
        Storage::fake('public');
        $device = (string) Str::uuid();
        $spot = [
            'latitude' => 42.6977,
            'longitude' => 23.3219,
        ];

        Pin::query()->create([
            'device_hash' => hash('sha256', $device),
            'message' => 'Expired',
            'latitude' => $spot['latitude'],
            'longitude' => $spot['longitude'],
            'expires_at' => now()->subMinute(),
        ]);

        $this->withHeader('X-Device-Id', $device)->post('/api/pins', [
            'message' => 'First',
            ...$spot,
            'duration' => '1h',
        ])->assertCreated();

        $this->withHeader('X-Device-Id', $device)->post('/api/pins', [
            'message' => 'Too close',
            'latitude' => $spot['latitude'] + 0.0002,
            'longitude' => $spot['longitude'],
            'duration' => '1h',
            'image' => UploadedFile::fake()->image('again.jpg'),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('spot')
            ->assertJsonPath('errors.spot.0', 'Вече имаш пин на това място.');

        $this->assertSame(2, Pin::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->withHeader('X-Device-Id', $device)->post('/api/pins', [
            'message' => 'Across town',
            'latitude' => $spot['latitude'] + 0.01,
            'longitude' => $spot['longitude'],
            'duration' => '1h',
        ])->assertCreated();

        $this->withHeader('X-Device-Id', (string) Str::uuid())->post('/api/pins', [
            'message' => 'Someone else',
            ...$spot,
            'duration' => '1h',
        ])->assertCreated();

        $this->assertSame(4, Pin::query()->count());
    }

    public function test_a_pin_needs_a_message_and_a_device(): void
    {
        $this->postJson('/api/pins', [
            'message' => 'Hello',
            'latitude' => 42.7,
            'longitude' => 23.3,
            'duration' => '5m',
        ])->assertUnprocessable()->assertJsonValidationErrors('device');

        $this->withHeader('X-Device-Id', (string) Str::uuid())->postJson('/api/pins', [
            'message' => '   ',
            'latitude' => 42.7,
            'longitude' => 23.3,
            'duration' => '5m',
        ])->assertUnprocessable()->assertJsonValidationErrors('message');
    }

    public function test_an_offensive_word_blocks_a_user_pin(): void
    {
        Setting::put('offensive_words', 'глупак, лош човек, ass');
        $device = (string) Str::uuid();
        $pin = [
            'latitude' => 42.7,
            'longitude' => 23.3,
            'duration' => '1h',
        ];

        $this->withHeader('X-Device-Id', $device)->postJson('/api/pins', [
            'message' => 'Този е Глупак!',
            ...$pin,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('message')
            ->assertJsonPath('errors.message.0', 'Съобщението съдържа забранена дума.');

        $this->withHeader('X-Device-Id', $device)->postJson('/api/pins', [
            'message' => 'Един лош човек чака',
            ...$pin,
        ])->assertUnprocessable()->assertJsonValidationErrors('message');

        $this->withHeader('X-Device-Id', $device)->postJson('/api/pins', [
            'message' => 'What an ass',
            ...$pin,
        ])->assertUnprocessable()->assertJsonValidationErrors('message');

        $this->withHeader('X-Device-Id', $device)->postJson('/api/pins', [
            'message' => 'A class nearby',
            ...$pin,
        ])->assertCreated();

        $this->assertSame(1, Pin::query()->count());
    }

    public function test_a_pin_can_carry_one_of_the_categories(): void
    {
        $device = (string) Str::uuid();

        $this->withHeader('X-Device-Id', $device)->postJson('/api/pins', [
            'message' => 'Keys by the bench',
            'latitude' => 42.7,
            'longitude' => 23.3,
            'duration' => '1h',
            'category' => 'lost',
        ])->assertCreated()->assertJsonPath('category', 'lost');

        $this->withHeader('X-Device-Id', $device)->postJson('/api/pins', [
            'message' => 'Somewhere else',
            'latitude' => 42.2,
            'longitude' => 24.7,
            'duration' => '1h',
            'category' => 'nope',
        ])->assertUnprocessable()->assertJsonValidationErrors('category');

        $this->withHeader('X-Device-Id', $device)->postJson('/api/pins', [
            'message' => 'No chip',
            'latitude' => 42.21,
            'longitude' => 24.71,
            'duration' => '1h',
            'category' => 'other',
        ])->assertCreated()->assertJsonPath('category', 'other');
    }

    public function test_a_pin_link_returns_that_pin_without_its_replies(): void
    {
        $owner = (string) Str::uuid();
        $stranger = (string) Str::uuid();

        $created = $this->withHeader('X-Device-Id', $owner)->postJson('/api/pins', [
            'message' => 'Bench by the gate',
            'latitude' => 42.43,
            'longitude' => 25.62,
            'duration' => '1h',
        ])->assertCreated();

        $id = $created->json('id');

        Reply::query()->create([
            'pin_id' => $id,
            'device_hash' => hash('sha256', $stranger),
            'message' => 'secret reply text',
            'author_only' => false,
        ]);

        $this->withHeader('X-Device-Id', $stranger)
            ->getJson('/api/pins/'.$id)
            ->assertOk()
            ->assertJsonPath('pin.id', $id)
            ->assertJsonPath('pin.message', 'Bench by the gate')
            ->assertJsonPath('pin.latitude', 42.43)
            ->assertJsonPath('pin.longitude', 25.62)
            ->assertJsonPath('pin.mine', false)
            ->assertJsonPath('pin.replied', true)
            ->assertDontSee('secret reply text');

        $this->withHeader('X-Device-Id', $owner)
            ->getJson('/api/pins/'.$id)
            ->assertOk()
            ->assertJsonPath('pin.mine', true)
            ->assertJsonPath('pin.replied', false);

        $this->getJson('/api/pins/999999')->assertNotFound();

        $this->travel(2)->hours();

        $this->getJson('/api/pins/'.$id)->assertNotFound();
    }

    public function test_an_upcoming_pin_is_visible_until_its_window_ends(): void
    {
        $device = (string) Str::uuid();
        $start = now()->addDays(3)->startOfSecond();

        $created = $this->withHeader('X-Device-Id', $device)->postJson('/api/pins', [
            'message' => 'Концерт в парка',
            'latitude' => 42.4258,
            'longitude' => 25.6345,
            'duration' => '1h',
            'kind' => 'upcoming',
            'starts_at' => $start->toIso8601String(),
        ]);

        $created->assertCreated()
            ->assertJsonPath('kind', 'upcoming')
            ->assertJsonPath('message', 'Концерт в парка');

        $pin = Pin::query()->first();
        $this->assertTrue($pin->starts_at->equalTo($start));
        $this->assertTrue($pin->expires_at->equalTo($start->copy()->addHour()));

        $bounds = [
            'north' => 42.5,
            'south' => 42.3,
            'east' => 25.8,
            'west' => 25.5,
        ];

        $this->getJson('/api/pins?'.http_build_query($bounds))
            ->assertOk()
            ->assertJsonPath('pins.0.kind', 'upcoming')
            ->assertJsonPath('pins.0.id', $pin->id);

        $this->getJson('/api/pins/latest')
            ->assertOk()
            ->assertJsonPath('pins.0.id', $pin->id);

        $this->travelTo($start->copy()->addMinutes(30));

        $this->getJson('/api/pins?'.http_build_query($bounds))
            ->assertOk()
            ->assertJsonCount(1, 'pins');

        $this->travelTo($start->copy()->addHours(2));

        $this->getJson('/api/pins?'.http_build_query($bounds))
            ->assertOk()
            ->assertJsonCount(0, 'pins');

        $this->getJson('/api/pins/'.$pin->id)->assertNotFound();
    }

    public function test_an_upcoming_pin_needs_a_future_date_within_a_year(): void
    {
        $device = (string) Str::uuid();

        $this->withHeader('X-Device-Id', $device)->postJson('/api/pins', [
            'message' => 'Без дата',
            'latitude' => 42.4,
            'longitude' => 25.6,
            'duration' => '1h',
            'kind' => 'upcoming',
        ])->assertUnprocessable()->assertJsonValidationErrors('starts_at');

        $this->withHeader('X-Device-Id', $device)->postJson('/api/pins', [
            'message' => 'Минало',
            'latitude' => 42.4,
            'longitude' => 25.6,
            'duration' => '1h',
            'kind' => 'upcoming',
            'starts_at' => now()->subHour()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('starts_at');

        $this->withHeader('X-Device-Id', $device)->postJson('/api/pins', [
            'message' => 'Далече',
            'latitude' => 42.4,
            'longitude' => 25.6,
            'duration' => '1h',
            'kind' => 'upcoming',
            'starts_at' => now()->addYears(2)->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('starts_at');

        $this->withHeader('X-Device-Id', $device)->postJson('/api/pins', [
            'message' => 'Без място',
            'latitude' => 42.4,
            'longitude' => 25.6,
            'duration' => '1h',
            'kind' => 'unassigned',
        ])->assertUnprocessable()->assertJsonValidationErrors('kind');

        $this->assertSame(0, Pin::query()->count());
    }

    public function test_a_started_upcoming_pin_becomes_a_normal_pin(): void
    {
        $started = Pin::query()->create([
            'device_hash' => hash('sha256', 'started'),
            'message' => 'Вече е започнало',
            'kind' => Pin::KIND_UPCOMING,
            'latitude' => 42.42,
            'longitude' => 25.63,
            'starts_at' => now()->subMinute(),
            'duration_minutes' => 180,
            'expires_at' => now()->addHours(3),
        ]);
        $later = Pin::query()->create([
            'device_hash' => hash('sha256', 'later'),
            'message' => 'Още не',
            'kind' => Pin::KIND_UPCOMING,
            'latitude' => 42.43,
            'longitude' => 25.64,
            'starts_at' => now()->addHour(),
            'duration_minutes' => 60,
            'expires_at' => now()->addHours(2),
        ]);
        $plain = Pin::query()->create([
            'device_hash' => hash('sha256', 'plain'),
            'message' => 'Обикновен',
            'kind' => Pin::KIND_NORMAL,
            'latitude' => 42.44,
            'longitude' => 25.65,
            'expires_at' => now()->addHour(),
        ]);
        $unassigned = Pin::query()->create([
            'device_hash' => hash('sha256', 'loose'),
            'message' => 'Без място',
            'kind' => Pin::KIND_UNASSIGNED,
            'starts_at' => now()->subMinute(),
            'duration_minutes' => 60,
            'expires_at' => now()->addHour(),
        ]);
        $ends = $started->expires_at->toIso8601String();

        $this->artisan('pins:promote-started')
            ->expectsOutput('Promoted 1 pin.')
            ->assertSuccessful();

        $this->assertSame(Pin::KIND_NORMAL, $started->fresh()->kind);
        $this->assertSame($ends, $started->fresh()->expires_at->toIso8601String());
        $this->assertSame(Pin::KIND_UPCOMING, $later->fresh()->kind);
        $this->assertSame(Pin::KIND_NORMAL, $plain->fresh()->kind);
        $this->assertSame(Pin::KIND_UNASSIGNED, $unassigned->fresh()->kind);
    }

    public function test_started_pins_are_promoted_every_minute(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('pins:promote-started')
            ->assertSuccessful();
    }

    public function test_city_counts_use_the_nearest_city_and_skip_hidden_pins(): void
    {
        Pin::query()->create([
            'device_hash' => hash('sha256', 'sofia'),
            'message' => 'В София',
            'latitude' => 42.6977,
            'longitude' => 23.3219,
            'expires_at' => now()->addHour(),
        ]);
        Pin::query()->create([
            'device_hash' => hash('sha256', 'varna'),
            'message' => 'Във Варна',
            'latitude' => 43.2141,
            'longitude' => 27.9147,
            'expires_at' => now()->addHour(),
        ]);
        Pin::query()->create([
            'device_hash' => hash('sha256', 'old'),
            'message' => 'Изтекло',
            'latitude' => 42.6977,
            'longitude' => 23.3219,
            'expires_at' => now()->subMinute(),
        ]);
        Pin::query()->create([
            'device_hash' => hash('sha256', 'loose'),
            'message' => 'Без място',
            'kind' => Pin::KIND_UNASSIGNED,
            'latitude' => 42.6977,
            'longitude' => 23.3219,
            'expires_at' => now()->addHour(),
        ]);
        Pin::query()->create([
            'device_hash' => hash('sha256', 'far'),
            'message' => 'Далече',
            'latitude' => 40.1,
            'longitude' => 20.1,
            'expires_at' => now()->addHour(),
        ]);

        $citiesResponse = $this->getJson('/api/cities')->assertOk();
        $this->assertStringContainsString('public', (string) $citiesResponse->headers->get('cache-control'));
        $this->assertStringContainsString('max-age=30', (string) $citiesResponse->headers->get('cache-control'));
        $cities = collect($citiesResponse->json('cities'));

        $this->assertSame(1, $cities->firstWhere('name', 'София')['count']);
        $this->assertSame(1, $cities->firstWhere('name', 'Варна')['count']);
        $this->assertSame(0, $cities->firstWhere('name', 'Пловдив')['count']);
        $this->assertSame(2, $cities->sum('count'));
    }

    public function test_search_finds_events_anywhere_and_ranks_the_closer_title(): void
    {
        $ends = now()->addDays(3);
        Pin::query()->create([
            'device_hash' => hash('sha256', 'exact'),
            'message' => 'Концерт',
            'latitude' => 42.6977,
            'longitude' => 23.3219,
            'expires_at' => $ends,
        ]);
        Pin::query()->create([
            'device_hash' => hash('sha256', 'title'),
            'message' => 'Концерт в залата',
            'description' => 'Билетите са на касата.',
            'latitude' => 43.2141,
            'longitude' => 27.9147,
            'kind' => Pin::KIND_UPCOMING,
            'starts_at' => now()->addDays(40),
            'expires_at' => now()->addDays(40)->addHours(3),
        ]);
        Pin::query()->create([
            'device_hash' => hash('sha256', 'blurb'),
            'message' => 'Вечер на площада',
            'description' => 'Голям Концерт довечера.',
            'latitude' => 42.15,
            'longitude' => 24.75,
            'expires_at' => $ends,
        ]);
        Pin::query()->create([
            'device_hash' => hash('sha256', 'expired-search'),
            'message' => 'Концерт вчера',
            'latitude' => 42.7,
            'longitude' => 23.3,
            'expires_at' => now()->subHour(),
        ]);
        Pin::query()->create([
            'device_hash' => hash('sha256', 'hidden-search'),
            'message' => 'Концерт скрит',
            'latitude' => 42.7,
            'longitude' => 23.3,
            'expires_at' => $ends,
            'suppressed_at' => now(),
        ]);
        Pin::query()->create([
            'device_hash' => hash('sha256', 'unassigned-search'),
            'message' => 'Концерт без място',
            'kind' => Pin::KIND_UNASSIGNED,
            'latitude' => 42.7,
            'longitude' => 23.3,
            'expires_at' => $ends,
        ]);

        foreach (range(1, 12) as $number) {
            Pin::query()->create([
                'device_hash' => hash('sha256', 'jazz-'.$number),
                'message' => 'Джаз '.$number,
                'latitude' => 42.5,
                'longitude' => 25.6,
                'expires_at' => $ends,
            ]);
        }

        $found = $this->getJson('/api/pins/search?q='.urlencode('Концерт'))
            ->assertOk()
            ->assertJsonCount(3, 'pins')
            ->assertJsonPath('pins.0.message', 'Концерт')
            ->assertJsonPath('pins.1.message', 'Концерт в залата')
            ->assertJsonPath('pins.2.message', 'Вечер на площада');

        $this->assertStringContainsString('private', (string) $found->headers->get('cache-control'));

        $this->getJson('/api/pins/search?q='.urlencode('Джаз'))
            ->assertOk()
            ->assertJsonCount(10, 'pins');

        $this->getJson('/api/pins/search?q=')
            ->assertOk()
            ->assertJsonCount(0, 'pins');
    }

    public function test_search_matches_latin_letters_to_cyrillic_as_well(): void
    {
        $ends = now()->addDays(2);
        Pin::query()->create([
            'device_hash' => hash('sha256', 'cyrillic-concert'),
            'message' => 'концерт в парка',
            'latitude' => 42.43,
            'longitude' => 25.64,
            'expires_at' => $ends,
        ]);
        Pin::query()->create([
            'device_hash' => hash('sha256', 'latin-concert'),
            'message' => 'Koncert night',
            'latitude' => 42.7,
            'longitude' => 23.32,
            'expires_at' => $ends,
        ]);
        Pin::query()->create([
            'device_hash' => hash('sha256', 'other-show'),
            'message' => 'Театър',
            'latitude' => 42.15,
            'longitude' => 24.75,
            'expires_at' => $ends,
        ]);

        $messages = collect($this->getJson('/api/pins/search?q=koncert')->assertOk()->json('pins'))
            ->pluck('message')
            ->all();

        $this->assertEqualsCanonicalizing(['концерт в парка', 'Koncert night'], $messages);
    }

    public function test_search_summarizes_a_city_and_time_words(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-28 10:00:00', 'Europe/Sofia'));

        try {
            $this->timedPin('zagora-today', 'Днес в залата', 42.4258, 25.6345, 0, 4);
            $this->timedPin('zagora-tomorrow', 'Утре в залата', 42.4258, 25.6345, 1, 32);
            $this->timedPin('zagora-later', 'След десет дни', 42.43, 25.64, 10, 18);
            $this->timedPin('zagora-far', 'След двайсет и пет дни', 42.43, 25.64, 25, 4);
            $this->timedPin('sofia-today', 'София днес', 42.6977, 23.3219, 0, 8);

            $city = $this->getJson('/api/pins/search?q='.urlencode('stara zagora'))
                ->assertOk()
                ->assertJsonPath('hints.0.kind', 'city')
                ->assertJsonPath('hints.0.city', 'Стара Загора')
                ->assertJsonPath('hints.0.suggested', false)
                ->assertJsonPath('hints.0.today', 1)
                ->assertJsonPath('hints.0.tomorrow', 1)
                ->assertJsonPath('hints.0.days', 3)
                ->assertJsonPath('hints.0.span', 20);

            $this->assertCount(1, $city->json('hints'));

            $this->getJson('/api/pins/search?q=dnes&here='.urlencode('Стара Загора'))
                ->assertOk()
                ->assertJsonPath('hints.0.kind', 'today')
                ->assertJsonPath('hints.0.city', 'Стара Загора')
                ->assertJsonPath('hints.0.suggested', true)
                ->assertJsonPath('hints.0.count', 1);

            $this->getJson('/api/pins/search?q='.urlencode('dnes v stara zagora'))
                ->assertOk()
                ->assertJsonPath('hints.0.kind', 'today')
                ->assertJsonPath('hints.0.city', 'Стара Загора')
                ->assertJsonPath('hints.0.suggested', false)
                ->assertJsonPath('hints.0.count', 1);

            $this->getJson('/api/pins/search?q='.urlencode('dnes stara zagora'))
                ->assertOk()
                ->assertJsonPath('hints.0.kind', 'today')
                ->assertJsonPath('hints.0.city', 'Стара Загора')
                ->assertJsonPath('hints.0.suggested', false)
                ->assertJsonPath('hints.0.count', 1);

            $this->getJson('/api/pins/search?q='.urlencode('утре в софия'))
                ->assertOk()
                ->assertJsonPath('hints.0.kind', 'tomorrow')
                ->assertJsonPath('hints.0.city', 'София')
                ->assertJsonPath('hints.0.suggested', false)
                ->assertJsonPath('hints.0.count', 1);

            $this->getJson('/api/pins/search?q='.urlencode('tiq dni').'&here='.urlencode('Стара Загора'))
                ->assertOk()
                ->assertJsonPath('hints.0.kind', 'soon')
                ->assertJsonPath('hints.0.count', 2)
                ->assertJsonPath('hints.0.span', 4)
                ->assertJsonPath('hints.0.suggested', true)
                ->assertJsonPath('hints.1.kind', 'today')
                ->assertJsonPath('hints.1.count', 1)
                ->assertJsonPath('hints.2.kind', 'tomorrow')
                ->assertJsonPath('hints.2.count', 1);

            $this->getJson('/api/pins/search?q=today&here='.urlencode('Пловдив'))
                ->assertOk()
                ->assertJsonPath('hints.0.city', 'Пловдив')
                ->assertJsonPath('hints.0.suggested', true)
                ->assertJsonPath('hints.0.count', 0);

            $this->getJson('/api/pins/search?q='.urlencode('dnes koncert'))
                ->assertOk()
                ->assertJsonPath('hints', []);
        } finally {
            Carbon::setTestNow();
        }
    }

    private function timedPin(string $hash, string $message, float $latitude, float $longitude, int $day, int $hours): void
    {
        $starts = now()->timezone('Europe/Sofia')->addDays($day)->setTime(18, 0);
        Pin::query()->create([
            'device_hash' => hash('sha256', $hash),
            'message' => $message,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'starts_at' => $starts,
            'expires_at' => $starts->copy()->addHours($hours),
        ]);
    }
}
