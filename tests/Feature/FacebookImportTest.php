<?php

namespace Tests\Feature;

use App\Models\FacebookRead;
use App\Models\Pin;
use App\Models\PinImport;
use App\Models\Setting;
use App\Services\FacebookEvents\Client;
use App\Services\FacebookEvents\EventRecord;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FacebookImportTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, array<string, mixed>> */
    private array $events = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-02 09:00', 'Europe/Sofia'));
        config(['services.atlas.key' => 'test-key', 'blip.facebook_pause_ms' => 0]);
        Setting::put('import_facebook_enabled', '1');
        Storage::fake('public');
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->answer($request));
    }

    public function test_a_new_event_is_read_once_and_saved_with_its_real_end(): void
    {
        $this->facebook('17001', "Концерт 𝟐𝟎𝟐𝟕\u{00A0}на живо", '2027-01-05 19:00', 'Tuesday, January 5, 2027 at 7:00 PM – 8:30 PM EET', [
            'description' => "Начало 19:00 на 05.01.2027.\n\nРезервации: тел. 0888 123 456\nВход свободен",
        ]);

        $this->import()->assertSuccessful();
        $pin = Pin::query()->where('external_id', '17001')->firstOrFail();

        $this->assertSame('Концерт 2027 на живо', $pin->message);
        $this->assertSame("Начало 19:00 на 05.01.2027.\n\nРезервации:\nВход свободен", $pin->description);
        $this->assertSame('2027-01-05 17:00:00', $pin->starts_at->toDateTimeString());
        $this->assertSame('2027-01-05 18:30:00', $pin->expires_at->toDateTimeString());
        $this->assertSame(Pin::KIND_UPCOMING, $pin->kind);
        $this->assertSame('pins/facebook-17001.jpg', $pin->image_path);
        $this->assertTrue(PinImport::query()->where('source', 'facebook')->firstOrFail()->successful);
        $this->assertSame(1, $this->asked('17001'));

        $this->import()->assertSuccessful();
        $this->assertSame(1, $this->asked('17001'));
        $this->assertSame(1, Pin::query()->where('source', 'facebook')->count());
    }

    public function test_an_event_from_one_date_to_another_is_one_pin(): void
    {
        $this->facebook('17002', 'Кукерски фестивал', '2027-01-22 07:00', 'Jan 22 at 7:00 AM – Jan 31 at 11:00 PM EET');
        $this->import(['--deep' => true])->assertSuccessful();

        $pin = Pin::query()->where('external_id', '17002')->firstOrFail();
        $this->assertSame('2027-01-22 07:00', $pin->starts_at->timezone('Europe/Sofia')->format('Y-m-d H:i'));
        $this->assertSame('2027-01-31 23:00', $pin->expires_at->timezone('Europe/Sofia')->format('Y-m-d H:i'));
    }

    public function test_the_end_is_read_from_the_words_of_facebook(): void
    {
        $start = Carbon::parse('2026-12-27 19:00', 'Europe/Sofia')->utc();
        $end = fn (string $text): ?string => EventRecord::endFromSentence($text, $start)?->timezone('Europe/Sofia')->format('Y-m-d H:i');

        $this->assertSame('2027-01-03 20:00', $end("Dec 27, 2026 at 7:00\u{202F}PM – Jan 3, 2027 at 8:00\u{202F}PM EET"));
        $this->assertSame('2027-01-03 20:00', $end('Dec 27 at 7:00 PM – Jan 3 at 8:00 PM EET'));
        $this->assertSame('2026-12-28 04:00', $end('Sunday, December 27, 2026 at 7:00 PM – 4:00 AM EET'));
        $this->assertNull($end('Sunday, December 27, 2026 at 7:00 PM EET'));
        $this->assertNull($end('Sunday, December 27, 2026 at 12:00 PM – 2:00 PM EST'));

        $menar = Carbon::parse('2027-01-15 18:00', 'Europe/Sofia')->utc();
        $this->assertSame('2027-01-30 23:59', EventRecord::endFromTitle('МЕНАР филм фест 2027 | 15-30 януари', $menar)?->timezone('Europe/Sofia')->format('Y-m-d H:i'));
        $this->assertNull(EventRecord::endFromTitle('Концерт 15 януари', $menar));

        // „8 days“ counts the dates, and both the first and the last are in it.
        $this->assertSame('2027-01-03 23:59', EventRecord::endFromDuration('8 days', $start)?->timezone('Europe/Sofia')->format('Y-m-d H:i'));
        $this->assertSame('2026-12-27 20:30', EventRecord::endFromDuration('1 hr 30 min', $start)?->timezone('Europe/Sofia')->format('Y-m-d H:i'));
    }

    public function test_an_event_that_is_known_costs_nothing(): void
    {
        $start = Carbon::parse('2027-01-06 19:00', 'Europe/Sofia');
        $this->facebook('17003', 'Запазен', '2027-01-06 19:00', '');
        $this->facebook('17004', 'Скрит от екипа', '2027-01-06 19:00', '');
        $this->facebook('17005', 'Умопомрачение - Стара Загора', '2027-01-06 19:00', '');
        $this->facebook('17006', 'Онлайн курс', '2027-01-06 19:00', '', ['online' => true]);
        $this->facebook('17015', 'Тьрсим обекти теракот фаянс', '2027-01-06 19:00', '');
        $this->facebookPin('17003', 'Запазен', 'Текст', $start->copy()->utc(), 120, null);
        $this->facebookPin('17004', 'Скрит от екипа', 'Текст', $start->copy()->utc(), 120, null)
            ->forceFill(['suppressed_at' => now(), 'expires_at' => now()])->save();
        $this->facebookPin('seller-1', 'Умопомрачение', 'Текст', $start->copy()->addMinutes(30)->utc(), 120, null)
            ->forceFill(['source' => 'bilet', 'message' => '„Умопомрачение“ на Стара Загора – комедия'])->save();
        $this->facebook('17007', 'Умопомрачение, комедия', '2027-01-06 19:00', '');

        $this->import()->assertSuccessful();

        foreach (['17003', '17004', '17006', '17007', '17015'] as $id) {
            $this->assertSame(0, $this->asked($id), $id);
        }

        $this->assertSame('duplicate', FacebookRead::query()->findOrFail('17007')->outcome);
        $this->assertSame(1, $this->asked('17005'));
    }

    public function test_another_date_is_read_again_and_replaces_the_old_one(): void
    {
        $this->facebook('17008', 'Урок по танци всяка неделя', '2027-01-03 17:30', 'Sunday, January 3, 2027 at 5:30 PM – 6:30 PM EET');
        $this->import()->assertSuccessful();

        $this->travelTo(Carbon::parse('2027-01-04 09:00', 'Europe/Sofia'));
        $this->facebook('17008', 'Урок по танци всяка неделя', '2027-01-10 17:30', 'Sunday, January 10, 2027 at 5:30 PM – 6:30 PM EET');
        $this->import()->assertSuccessful();

        $pin = Pin::query()->where('external_id', '17008')->firstOrFail();
        $this->assertSame('2027-01-10 17:30', $pin->starts_at->timezone('Europe/Sofia')->format('Y-m-d H:i'));
        $this->assertSame('2027-01-10 18:30', $pin->expires_at->timezone('Europe/Sofia')->format('Y-m-d H:i'));
        $this->assertSame(60, $pin->duration_minutes);
    }

    public function test_an_event_abroad_is_left_out_and_not_paid_for_twice(): void
    {
        $this->facebook('17009', 'Стара Загора в Солун', '2027-01-06 19:00', '', ['city' => 'Thessaloniki, Greece', 'address' => 'Egnatia 1', 'latitude' => 40.6, 'longitude' => 22.9]);
        $this->facebook('17014', 'Midland vs Galva Basketball', '2027-01-06 21:00', '', ['city' => 'Varna, Illinois', 'address' => null, 'latitude' => null, 'longitude' => null]);
        $this->facebook('17010', 'Среща Стара Загора', '2027-01-06 12:00', '', ['city' => null, 'address' => null, 'place' => null, 'latitude' => null, 'longitude' => null]);

        $this->import()->assertSuccessful();
        $this->import()->assertSuccessful();

        $this->assertNull(Pin::query()->where('external_id', '17009')->first());
        $this->assertSame(1, $this->asked('17009'));
        $this->assertNull(Pin::query()->where('external_id', '17014')->first());
        $this->assertSame(Pin::KIND_UNASSIGNED, Pin::query()->where('external_id', '17010')->firstOrFail()->kind);
    }

    public function test_a_run_never_spends_more_than_its_credits(): void
    {
        foreach (range(1, 9) as $index) {
            $this->facebook('1800'.$index, 'Събитие номер '.$index, '2027-01-0'.$index.' 19:00', '');
        }

        $this->import(['--credits' => 5])->expectsOutputToContain('CREDITS spent=5')->assertSuccessful();
        Http::assertSentCount(5 + Pin::query()->whereNotNull('image_path')->count());
    }

    public function test_a_search_with_more_than_one_page_asks_for_fewer_days(): void
    {
        foreach (range(2, 9) as $day) {
            $this->facebook('1900'.$day, 'Вечер '.$day, '2027-01-0'.$day.' 20:00', '');
            $this->facebook('1910'.$day, 'Сутрин '.$day, '2027-01-0'.$day.' 11:00', '');
        }

        $this->import()->assertSuccessful();
        // From the 2nd, 09:00, to the 8th: seven evenings and seven mornings.
        $this->assertSame(14, Pin::query()->whereDate('starts_at', '<=', '2027-01-08')->count());
    }

    public function test_cities_are_shared_between_lanes(): void
    {
        $this->artisan('pins:import-facebook', ['--lane' => '1/14', '--credits' => 50])
            ->expectsOutputToContain('CITY Пловдив')
            ->expectsOutputToContain('CITY Велико Търново')
            ->expectsOutputToContain('COUNTS {"upcoming":0')
            ->doesntExpectOutputToContain('CITY София')
            ->assertSuccessful();
    }

    public function test_a_city_that_had_no_credits_left_is_the_first_one_tomorrow(): void
    {
        $this->artisan('pins:import-facebook', ['--lane' => '1/14', '--credits' => 4])
            ->expectsOutputToContain('CITY Пловдив')
            ->expectsOutputToContain('BUDGET Велико Търново')
            ->assertSuccessful();

        $this->travel(1)->days();
        \Illuminate\Support\Facades\Cache::put('facebook-city-read:110234925673168', now()->getTimestamp());
        $this->artisan('pins:import-facebook', ['--lane' => '1/14', '--credits' => 4])
            ->expectsOutputToContain('CITY Велико Търново')
            ->assertSuccessful();
    }

    public function test_big_cities_are_read_every_night_and_the_others_every_second(): void
    {
        $nights = [];

        foreach (range(0, 4) as $night) {
            \Illuminate\Support\Facades\Artisan::call('pins:import-facebook', ['--credits' => 2000]);
            preg_match_all('/CITY (.+?) saved/u', \Illuminate\Support\Facades\Artisan::output(), $found);
            $nights[$night] = $found[1];
            $this->travel(1)->days();
        }

        // Nothing was read before the first night, so it reads them all.
        $this->assertCount(28, $nights[0]);

        foreach ([1, 2, 3] as $night) {
            foreach (['София', 'Пловдив', 'Варна', 'Бургас'] as $big) {
                $this->assertContains($big, $nights[$night]);
            }

            $this->assertCount(16, $nights[$night]);
            $this->assertCount(28, array_unique([...$nights[$night], ...$nights[$night + 1]]));
        }
    }

    public function test_it_stops_when_the_credits_or_the_key_are_gone(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.scrapeatlas.com/*' => Http::response(['success' => false], 402)]);

        $this->artisan('pins:import-facebook')->expectsOutputToContain('no credits left')->assertFailed();
        $this->assertFalse(PinImport::query()->firstOrFail()->successful);

        config(['services.atlas.key' => null]);
        $this->artisan('pins:import-facebook')->expectsOutputToContain('ATLAS key is missing')->assertFailed();
    }

    public function test_the_import_does_nothing_when_it_is_turned_off(): void
    {
        Setting::put('import_facebook_enabled', '0');
        $this->artisan('pins:import-facebook')->expectsOutputToContain('turned off')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_every_city_is_read_once_a_day(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'pins:import-facebook'));

        $this->assertNotNull($event);
        $this->assertSame('10 2 * * *', $event->expression);
        $this->assertStringEndsWith('pins:import-facebook --lanes=4', $event->command);
    }

    public function test_a_placed_pin_stays_where_the_team_put_it(): void
    {
        $this->facebook('17011', 'Преместен', '2027-01-06 19:00', '');
        $this->import()->assertSuccessful();
        $pin = Pin::query()->where('external_id', '17011')->firstOrFail();
        $pin->forceFill(['latitude' => 42.43, 'longitude' => 25.61, 'placed_manually' => true])->save();

        $this->artisan('pins:import-facebook', ['--refresh' => true, '--old' => true])->assertSuccessful();
        $this->assertSame(1, $this->asked('17011'));
        $this->artisan('pins:import-facebook', ['--refresh' => true])->assertSuccessful();

        $this->assertSame(2, $this->asked('17011'));
        $this->assertEqualsWithDelta(42.43, $pin->fresh()->latitude, 0.00001);
    }

    public function test_a_cancelled_event_leaves_the_map_when_it_is_read_again(): void
    {
        $this->facebook('17012', 'Морски концерт', '2027-01-06 19:00', '');
        $this->import()->assertSuccessful();
        $pin = Pin::query()->where('external_id', '17012')->firstOrFail();
        $this->assertTrue($pin->isPublic());

        $this->events['17012']['cancelled'] = true;
        $this->artisan('pins:import-facebook', ['--refresh' => true])->assertSuccessful();
        $this->assertFalse($pin->fresh()->isPublic());
    }

    public function test_an_event_found_under_the_wrong_city_is_saved_where_it_is(): void
    {
        $this->facebook('17013', 'Концерт във Варна', '2027-01-06 19:00', '', ['city' => 'Varna, Bulgaria', 'latitude' => 43.2, 'longitude' => 27.9]);
        $this->import()->assertSuccessful();

        $this->assertEqualsWithDelta(43.2, Pin::query()->where('external_id', '17013')->sole()->latitude, 0.00001);
    }

    public function test_days_with_their_own_ids_are_one_pin(): void
    {
        foreach (['05', '06', '07'] as $index => $day) {
            $this->facebook('1700'.(20 + $index), 'Следи от светлина', '2027-01-'.$day.' 10:00', '', ['description' => 'Една изложба.']);
        }

        $this->import()->assertSuccessful();

        $pin = Pin::query()->where('source', 'facebook')->sole();
        $this->assertSame('2027-01-05', $pin->starts_at->toDateString());
        $this->assertSame('2027-01-07', $pin->expires_at->toDateString());
    }

    public function test_only_a_facebook_cover_can_be_fetched(): void
    {
        $this->assertTrue(Client::isCoverUrl('https://scontent.xx.fbcdn.net/v/t39/cover.jpg'));
        $this->assertFalse(Client::isCoverUrl('https://scontent.xx.fbcdn.net/../secret.jpg'));
        $this->assertFalse(Client::isCoverUrl('https://evil.example/cover.jpg'));
        $this->assertFalse(Client::isCoverUrl('http://scontent.xx.fbcdn.net/v/t39/cover.jpg'));
    }

    public function test_collapse_command_folds_existing_day_copies(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('pins/facebook-1008.jpg', 'a');
        Storage::disk('public')->put('pins/facebook-1013.jpg', 'b');
        $description = 'Изложбата може да бъде разгледана до 15 декември.';
        $first = $this->facebookPin('1008', 'Следи от светлина', $description, now()->addDays(7), 480, 'pins/facebook-1008.jpg');
        $second = $this->facebookPin('1013', 'Следи от светлина', $description, now(), 480, 'pins/facebook-1013.jpg');
        $other = $this->facebookPin('2001', 'Следи от светлина', 'Друг текст.', now()->addDay(), 180, null);
        $later = $this->facebookPin('2002', 'Следи от светлина', $description, now()->addDays(40), 480, null);

        $this->artisan('pins:collapse-facebook-runs')
            ->expectsOutputToContain('Collapsed 1 runs, removed 1 pins.')
            ->assertSuccessful();

        $first->refresh();
        $this->assertNull($second->fresh());
        $this->assertNotNull($other->fresh());
        $this->assertNotNull($later->fresh());
        $this->assertEqualsWithDelta(now()->getTimestamp(), $first->starts_at->getTimestamp(), 1);
        $this->assertEqualsWithDelta(now()->addDays(7)->addMinutes(480)->getTimestamp(), $first->expires_at->getTimestamp(), 1);
        $this->assertSame('pins/facebook-1008.jpg', $first->image_path);
        $this->assertTrue(Storage::disk('public')->exists('pins/facebook-1008.jpg'));
        $this->assertFalse(Storage::disk('public')->exists('pins/facebook-1013.jpg'));
    }

    private function import(array $options = []): \Illuminate\Testing\PendingCommand
    {
        return $this->artisan('pins:import-facebook', ['city' => 'stara-zagora', ...$options]);
    }

    private function asked(string $id): int
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'event/details') && $request['id'] === $id)->count();
    }

    /**
     * @param  array<string, mixed>  $more
     */
    private function facebook(string $id, string $name, string $start, string $sentence, array $more = []): void
    {
        $this->events[$id] = [
            'name' => $name, 'start' => Carbon::parse($start, 'Europe/Sofia')->utc(), 'sentence' => $sentence,
            'city' => 'Stara Zagora, Bulgaria', 'address' => 'бул. Цар Симеон Велики 108', 'place' => 'Културен център',
            'latitude' => 42.4245, 'longitude' => 25.6294, 'description' => 'Описание '.$id, 'online' => false, ...$more,
        ];
    }

    private function answer(Request $request): mixed
    {
        $url = $request->url();
        $paid = ['X-Credits-Charged' => '1', 'X-Credits-Remaining' => '5000'];

        if (str_contains($url, 'fbcdn.net')) {
            return Http::response($this->jpegBytes(), 200, ['Content-Type' => 'image/jpeg']);
        }

        if (! str_starts_with($url, 'https://api.scrapeatlas.com/v1/facebook/') || ! $request->hasHeader('x-api-key', 'test-key')) {
            return Http::response('unexpected', 400);
        }

        if (str_contains($url, 'event/details')) {
            $event = $this->events[$request['id']];

            return Http::response(['success' => true, 'data' => [
                'event' => [
                    'eventId' => (string) $request['id'], 'name' => $event['name'], 'description' => $event['description'],
                    'coverPhotoUrl' => 'https://scontent.xx.fbcdn.net/v/cover.jpg', 'isOnline' => $event['online'], 'isCanceled' => $event['cancelled'] ?? false,
                    'startAt' => $event['start']->toIso8601ZuluString(), 'dayTimeSentence' => $event['sentence'],
                ],
                'schedule' => ['startAt' => null, 'endAt' => null, 'dayTimeSentence' => $event['sentence'], 'duration' => null],
                'location' => ['name' => $event['place'], 'address' => $event['address'], 'city' => $event['city'], 'latitude' => $event['latitude'], 'longitude' => $event['longitude']],
            ]], 200, $paid);
        }

        // The city page is empty for a small city. The search shows seven events and a cursor that does not work.
        $found = ! str_contains($url, 'events/search') ? [] : array_filter($this->events, fn (array $event): bool => $event['start']->copy()->timezone('Europe/Sofia')->toDateString() >= $request['date_from']
            && $event['start']->copy()->timezone('Europe/Sofia')->toDateString() <= $request['date_to']);
        $rows = [];

        foreach (array_slice($found, 0, 7, true) as $id => $event) {
            $rows[] = ['id' => (string) $id, 'name' => $event['name'], 'start_timestamp' => $event['start']->getTimestamp(), 'is_online' => $event['online']];
        }

        return Http::response(['success' => true, 'data' => ['items' => $rows], 'cursor' => count($found) > 7 ? 'next' : null], 200, $paid);
    }

    private function facebookPin(string $externalId, string $message, string $description, \Illuminate\Support\Carbon $start, int $minutes, ?string $image): Pin
    {
        return Pin::query()->create([
            'device_hash' => hash('sha256', 'kostaa-import:facebook'),
            'message' => $message,
            'description' => $description,
            'category' => 'event',
            'kind' => Pin::KIND_UPCOMING,
            'latitude' => 42.40252,
            'longitude' => 25.57238,
            'starts_at' => $start,
            'duration_minutes' => $minutes,
            'expires_at' => $start->copy()->addMinutes($minutes),
            'source' => 'facebook',
            'external_id' => $externalId,
            'source_url' => 'https://www.facebook.com/events/'.$externalId.'/',
            'image_path' => $image,
        ]);
    }

    private function jpegBytes(): string
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagejpeg($image, null, 80);
        imagedestroy($image);

        return (string) ob_get_clean();
    }
}
