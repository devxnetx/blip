<?php

namespace Tests\Feature;

use App\Models\Pin;
use App\Models\Reply;
use App\Support\PinPage;
use App\Support\Stay22;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PinPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_phone_can_open_the_list_when_the_map_cannot_be_drawn(): void
    {
        $phone = ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)'];

        $this->withHeaders($phone)->get('/pins/sofiia')->assertOk()->assertSee('board is-list', false);
        $this->withHeaders($phone)->get('/pins/sofiia?list=1')
            ->assertOk()
            ->assertSee('board is-list', false);
        $this->get('/map')
            ->assertOk()
            ->assertSee('id="map-fallback"', false)
            ->assertSee('/pins/sofiia?list=1', false)
            ->assertDontSee('unpkg.com', false);
    }

    public function test_a_city_filters_the_pin_list_and_a_pin_has_its_own_page(): void
    {
        $here = $this->pin('Концерт на площада', 42.4258, 25.6345, [
            'description' => 'Голям концерт в центъра.',
            'category' => 'event',
            'source' => 'eventibg',
            'kind' => Pin::KIND_UPCOMING,
            'starts_at' => now()->addDay(),
            'expires_at' => now()->addDays(2),
        ]);
        $sport = $this->pin('Мач в парка', 42.43, 25.64, [
            'category' => 'sport',
            'source' => 'eventibg',
            'image_path' => 'pins/match.jpg',
        ]);
        $far = $this->pin('Далечен пин', 42.4758, 25.6345, [
            'source' => 'eventibg',
        ]);
        $sofia = $this->pin('Софийска бележка', 42.6977, 23.3219);
        $secret = Reply::query()->create([
            'pin_id' => $here->id,
            'device_hash' => hash('sha256', 'secret'),
            'message' => 'скрит отговор',
            'author_only' => true,
        ]);
        Reply::query()->create([
            'pin_id' => $here->id,
            'device_hash' => hash('sha256', 'public'),
            'message' => 'публичен отговор',
            'author_only' => false,
        ]);

        $path = PinPage::path($here);
        $this->assertNotNull($path);
        $this->assertStringStartsWith('/pins/stara-zagora/', $path);

        $this->get('/pins')
            ->assertOk()
            ->assertSee('Градове')
            ->assertSee('Стара Загора')
            ->assertSee('Избери град, после пин.')
            ->assertSee('Пинове')
            ->assertSee('class="map-link"', false)
            ->assertSee('id="pin-map"', false)
            ->assertSee('.maplibregl-map', false)
            ->assertSee('font-family: "Sofia Sans", sans-serif', false)
            ->assertDontSee('id="admin-cog"', false);

        $this->get('/pins/stara-zagora')
            ->assertOk()
            ->assertSee($here->message)
            ->assertSee($sport->message)
            ->assertSee($far->message)
            ->assertDontSee($sofia->message)
            ->assertSee('Избери пин от списъка.')
            ->assertSee('Всички')
            ->assertSee('href="'.$path, false)
            ->assertSee('/storage/pins/match.jpg', false)
            ->assertDontSee('stay22.com/embed', false);

        $this->get('/pins/stara-zagora?category=sport')
            ->assertOk()
            ->assertSee($sport->message)
            ->assertDontSee($here->message)
            ->assertDontSee($far->message);

        $this->get('/pins/stara-zagora?km=1')
            ->assertOk()
            ->assertSee($here->message)
            ->assertDontSee($far->message);

        $this->get($path)
            ->assertOk()
            ->assertSee('<h1>'.$here->message.'</h1>', false)
            ->assertSee('Голям концерт в центъра.')
            ->assertSee('утре в')
            ->assertDontSee('Предстоящо')
            ->assertSee('публичен отговор')
            ->assertDontSee($secret->message)
            ->assertDontSee($sofia->message)
            ->assertSee('application/ld+json', false)
            ->assertSee('"@type": "Event"', false)
            ->assertSee('OfflineEventAttendanceMode', false)
            ->assertDontSee('id="pin-map"', false)
            ->assertDontSee('class="bubble"', false)
            ->assertSee('class="stay-map"', false)
            ->assertSee('Места за настаняване')
            ->assertSee('https://www.stay22.com/embed/gm?', false)
            ->assertSee('aid=kostaa', false)
            ->assertSee('campaign=pin-'.$here->id, false)
            ->assertSee('Отвори в картата')
            ->assertSee('Копирай адреса')
            ->assertSee('Сподели')
            ->assertSee('Докладвай')
            ->assertSee('data-reason="wrong_info"', false)
            ->assertSee('Грешна информация')
            ->assertSee('id="pin-report-modal"', false)
            ->assertSee('id="pin-notice"', false)
            ->assertSee('Докладът е изпратен.')
            ->assertSee('class="pin-head"', false)
            ->assertSee('class="pin-foot"', false)
            ->assertDontSee('min-width: 1460px', false)
            ->assertSee('viewmode=map', false)
            ->assertSee('hotelsapi=booking', false)
            ->assertSee('showhotels=true', false)
            ->assertSee('showairbnbs=true', false)
            ->assertSee('showothers=false', false)
            ->assertSee('disablerentals=true', false)
            ->assertSee('hidebrandlogo=true', false)
            ->assertSee('hidesearchbar=true', false)
            ->assertSee('hidemappanels=true', false)
            ->assertSee('markerimage=', false)
            ->assertDontSee('listviewexpand=', false)
            ->assertDontSee('viewmode=all', false);

        $this->get(PinPage::path($sport))
            ->assertOk()
            ->assertDontSee('id="pin-map"', false)
            ->assertSee('class="stay-map"', false)
            ->assertSee('/storage/pins/match.jpg', false)
            ->assertSee('markerimage=', false)
            ->assertSee('storage%2Fpins%2Fmatch.jpg', false);

        $this->get('/pins/stara-zagora/wrong-name-'.$here->id)
            ->assertRedirect($path);

        $this->get('/pins/sofia/'.PinPage::token($here))
            ->assertRedirect($path);

        $this->get(PinPage::path($far))
            ->assertOk()
            ->assertSee('"@type": "Place"', false)
            ->assertDontSee('"@type": "Event"', false);
    }

    public function test_a_phone_gets_the_same_pages_as_a_search_engine(): void
    {
        $here = $this->pin('Концерт на площада', 42.4258, 25.6345);
        $path = PinPage::path($here);
        $iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
        $android = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36';
        $googlebot = 'Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.71 Mobile Safari/537.36 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

        $this->get('/pins', ['User-Agent' => $iphone])->assertOk()->assertSee('class="phone-bar"', false);
        $this->get('/pins/stara-zagora', ['User-Agent' => $iphone])
            ->assertOk()
            ->assertSee('<h1>Стара Загора</h1>', false)
            ->assertSee('class="city-strip"', false)
            ->assertSee('href="'.route('map', ['city' => 'stara-zagora']).'"', false)
            ->assertSee('Концерт на площада');
        $this->get($path, ['User-Agent' => $android])
            ->assertOk()
            ->assertSee('Концерт на площада')
            ->assertSee('Отвори в картата')
            ->assertSee('id="nav-burger"', false)
            ->assertSee('id="site-menu"', false)
            ->assertSee('position: sticky', false)
            ->assertSee('class="back-link"', false)
            ->assertSee('Още в Стара Загора')
            ->assertSee('href="'.route('pins').'"', false);
        $this->get($path, ['User-Agent' => $googlebot])->assertOk();

        $this->get('/', ['User-Agent' => $iphone])
            ->assertOk()
            ->assertSee('class="pins-link"', false)
            ->assertSee('class="discord-link"', false)
            ->assertSee('Виж картата');

        $this->get('/changelog', ['User-Agent' => $iphone])
            ->assertOk()
            ->assertSee('href="'.route('pins').'"', false);
    }

    public function test_missing_and_hidden_pins_stay_out_of_the_sitemap(): void
    {
        $live = $this->pin('Жив пин', 42.4258, 25.6345, ['source' => 'eventibg']);
        $expired = $this->pin('Стар пин', 42.4258, 25.6345, ['expires_at' => now()->subMinute()]);

        $this->get('/pins/stara-zagora/'.PinPage::token($expired))->assertNotFound();
        $this->get('/pins/no-such-city')->assertNotFound();

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('content-type', 'application/xml; charset=UTF-8')
            ->assertSee('/</loc>', false)
            ->assertSee('/changelog</loc>', false)
            ->assertDontSee('/about</loc>', false)
            ->assertSee('/how</loc>', false)
            ->assertSee('/contact</loc>', false)
            ->assertSee('/support</loc>', false)
            ->assertSee('/map</loc>', false)
            ->assertSee('/media</loc>', false)
            ->assertDontSee('/history</loc>', false)
            ->assertSee('/sitemap</loc>', false)
            ->assertSee('/pins</loc>', false)
            ->assertSee('/pins?category=seeking</loc>', false)
            ->assertSee('/pins/stara-zagora</loc>', false)
            ->assertDontSee('discord.com', false)
            ->assertSee(PinPage::path($live), false)
            ->assertDontSee(PinPage::token($expired), false)
            ->assertDontSee('/admin', false);

        $this->get('/sitemap')
            ->assertOk()
            ->assertHeader('content-type', 'text/html; charset=UTF-8')
            ->assertSee('Страници')
            ->assertSee('Градове')
            ->assertSee('Категории')
            ->assertSee('Стара Загора')
            ->assertSee('Търся')
            ->assertSee('Как работи')
            ->assertSee('/pins/stara-zagora', false)
            ->assertSee('/pins?category=seeking', false)
            ->assertDontSee('<urlset', false);

        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Sitemap:', false)
            ->assertSee('/sitemap.xml', false);
    }

    public function test_an_anonymous_pin_stays_on_the_board_and_out_of_search(): void
    {
        $note = $this->pin('Лична бележка', 42.4258, 25.6345, [
            'description' => 'Само за хората наоколо.',
            'image_path' => 'pins/note.jpg',
        ]);
        $event = $this->pin('Градски концерт', 42.426, 25.635, [
            'source' => 'eventibg',
            'category' => 'event',
            'description' => 'На площада.',
        ]);
        $notePath = PinPage::path($note);
        $eventPath = PinPage::path($event);

        $this->get($notePath)
            ->assertOk()
            ->assertSee('<h1>'.$note->message.'</h1>', false)
            ->assertSee('Само за хората наоколо.')
            ->assertSee('property="og:title"', false)
            ->assertSee('name="twitter:card"', false)
            ->assertSee('name="robots" content="noindex"', false)
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee('/pin-photo/'.$note->id, false)
            ->assertDontSee('application/ld+json', false)
            ->assertDontSee('stay22.com/embed', false);

        $this->get($eventPath)
            ->assertOk()
            ->assertDontSee('name="robots"', false)
            ->assertSee('application/ld+json', false);

        $board = $this->get('/pins/stara-zagora')->assertOk();
        $board->assertSee($note->message)
            ->assertSee($event->message);
        $html = $board->getContent();
        $this->assertStringContainsString('href="'.$notePath.'?km=18" rel="nofollow" data-nosnippet', $html);
        $this->assertStringContainsString('href="'.$eventPath.'?km=18"', $html);
        $this->assertStringNotContainsString('href="'.$eventPath.'?km=18" rel="nofollow"', $html);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee($eventPath, false)
            ->assertDontSee($notePath, false);

        $this->get('/map?pin='.$note->id)
            ->assertOk()
            ->assertSee($note->message.' — Kostaa', false)
            ->assertSee('name="robots" content="noindex"', false)
            ->assertHeader('X-Robots-Tag', 'noindex');

        $this->get('/map?pin='.$event->id)
            ->assertOk()
            ->assertSee($event->message.' — Kostaa', false)
            ->assertDontSee('name="robots"', false);

        $this->get('/pin-photo/'.$event->id)->assertNotFound();
    }

    public function test_upcoming_time_is_relative_and_red_inside_twenty_four_hours(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'Europe/Sofia'));

        try {
            $soon = $this->pin('Скоро концерт', 42.4258, 25.6345, [
                'kind' => Pin::KIND_UPCOMING,
                'starts_at' => now()->addHours(3)->utc(),
                'expires_at' => now()->addHours(4)->utc(),
            ]);
            $later = Carbon::parse('2026-11-27 19:00:00', 'Europe/Sofia')->utc();
            $ahead = $this->pin('След два дни', 42.426, 25.635, [
                'kind' => Pin::KIND_UPCOMING,
                'starts_at' => $later,
                'expires_at' => $later->copy()->addDay(),
            ]);
            $within = $this->pin('Точно дванадесет', 42.427, 25.636, [
                'kind' => Pin::KIND_UPCOMING,
                'starts_at' => now()->addHours(12)->utc(),
                'expires_at' => now()->addHours(13)->utc(),
            ]);
            $edge = $this->pin('Точно двадесет и четири', 42.428, 25.637, [
                'kind' => Pin::KIND_UPCOMING,
                'starts_at' => now()->addHours(24)->utc(),
                'expires_at' => now()->addHours(25)->utc(),
            ]);

            $this->assertTrue(PinPage::startsSoon($soon));
            $this->assertTrue(PinPage::startsSoon($within));
            $this->assertFalse(PinPage::startsSoon($ahead));
            $this->assertFalse(PinPage::startsSoon($edge));
            $this->assertSame('след 3 часа', PinPage::whenLabel($soon));
            $this->assertSame('след 12 часа', PinPage::whenLabel($within));
            $this->assertSame('след 2 дни в 19:00', PinPage::whenLabel($ahead));
            $this->assertSame('утре в 10:00', PinPage::whenLabel($edge));
            $this->assertStringNotContainsString('Предстоящо', PinPage::whenLabel($soon));

            $this->get(PinPage::path($soon))
                ->assertOk()
                ->assertSee('след 3 часа', false)
                ->assertDontSee('след 3 часа в', false)
                ->assertSee('class="soon"', false)
                ->assertDontSee('Предстоящо');

            $this->get(PinPage::path($ahead))
                ->assertOk()
                ->assertSee('след 2 дни в 19:00', false);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_upcoming_time_follows_the_sofia_calendar_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-25 22:30:00', 'Europe/Sofia'));

        try {
            $tonight = $this->pin('До полунощ', 42.4258, 25.6345, [
                'kind' => Pin::KIND_UPCOMING,
                'starts_at' => Carbon::parse('2026-11-25 23:10:00', 'Europe/Sofia')->utc(),
                'expires_at' => Carbon::parse('2026-11-26 01:00:00', 'Europe/Sofia')->utc(),
            ]);
            $hour = $this->pin('След час', 42.426, 25.635, [
                'kind' => Pin::KIND_UPCOMING,
                'starts_at' => Carbon::parse('2026-11-25 23:30:00', 'Europe/Sofia')->utc(),
                'expires_at' => Carbon::parse('2026-11-26 01:00:00', 'Europe/Sofia')->utc(),
            ]);
            $tomorrow = $this->pin('След полунощ', 42.427, 25.636, [
                'kind' => Pin::KIND_UPCOMING,
                'starts_at' => Carbon::parse('2026-11-26 01:15:00', 'Europe/Sofia')->utc(),
                'expires_at' => Carbon::parse('2026-11-26 03:00:00', 'Europe/Sofia')->utc(),
            ]);
            $later = $this->pin('След два дни рано', 42.428, 25.637, [
                'kind' => Pin::KIND_UPCOMING,
                'starts_at' => Carbon::parse('2026-11-27 08:00:00', 'Europe/Sofia')->utc(),
                'expires_at' => Carbon::parse('2026-11-27 10:00:00', 'Europe/Sofia')->utc(),
            ]);

            $this->assertSame('след 40 мин', PinPage::whenLabel($tonight));
            $this->assertSame('след 1 час', PinPage::whenLabel($hour));
            $this->assertSame('утре в 01:15', PinPage::whenLabel($tomorrow));
            $this->assertSame('след 2 дни в 08:00', PinPage::whenLabel($later));

            $this->get('/pins/stara-zagora')
                ->assertOk()
                ->assertSee('след 40 мин', false)
                ->assertSeeInOrder(['Днес', 'след 40 мин', 'Утре', '01:15', 'Петък, 27 ноември', '08:00']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_started_event_shows_the_time_left_in_red(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'Europe/Sofia'));

        try {
            $started = $this->pin('Киномания', 42.4258, 25.6345, [
                'kind' => Pin::KIND_NORMAL,
                'category' => 'event',
                'starts_at' => Carbon::parse('2026-11-17 18:30:00', 'Europe/Sofia')->utc(),
                'duration_minutes' => 12 * 24 * 60,
                'expires_at' => Carbon::parse('2026-11-29 10:55:00', 'Europe/Sofia')->utc(),
            ]);
            $note = $this->pin('Бележка без начало', 42.4262, 25.635, [
                'kind' => Pin::KIND_NORMAL,
            ]);

            $this->assertTrue(PinPage::startsSoon($started));
            $this->assertFalse(PinPage::startsSoon($note));
            $this->assertSame('още 4 дни и 55 мин', PinPage::whenLabel($started));

            $this->get(PinPage::path($started))
                ->assertOk()
                ->assertSee('още 4 дни и 55 мин', false)
                ->assertSee('class="soon"', false);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_a_stay_map_uses_the_event_dates_and_skips_notes(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 12:00:00', 'Europe/Sofia'));

        try {
            $cup = $this->pin('Купа', 42.4258, 25.6345, [
                'category' => 'sport',
                'starts_at' => Carbon::parse('2026-12-03 15:00:00', 'Europe/Sofia')->utc(),
                'expires_at' => Carbon::parse('2026-12-06 18:00:00', 'Europe/Sofia')->utc(),
            ]);
            $ended = $this->pin('Минало', 42.426, 25.635, [
                'category' => 'event',
                'starts_at' => Carbon::parse('2026-11-01 19:00:00', 'Europe/Sofia')->utc(),
                'expires_at' => Carbon::parse('2026-11-01 22:00:00', 'Europe/Sofia')->utc(),
            ]);
            $note = $this->pin('Загубено куче', 42.427, 25.636, [
                'category' => 'lost',
            ]);

            $this->get(PinPage::path($cup))
                ->assertOk()
                ->assertSee('checkin=2026-12-04', false)
                ->assertSee('checkout=2026-12-07', false)
                ->assertSee('lat=42.4258', false)
                ->assertSee('lng=25.6345', false)
                ->assertSee('zoom=13', false)
                ->assertSee('viewmode=map', false)
                ->assertSee('venue='.rawurlencode('Купа'), false)
                ->assertSee('markerimage=', false)
                ->assertSee('brand%2Ficon-512.png', false)
                ->assertDontSee('listviewexpand=', false);

            $endedUrl = Stay22::embedUrl($ended);
            $this->assertNotNull($endedUrl);
            $this->assertStringNotContainsString('checkin=', $endedUrl);

            $this->get(PinPage::path($note))
                ->assertOk()
                ->assertDontSee('stay22.com/embed', false);
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function pin(string $message, float $latitude, float $longitude, array $extra = []): Pin
    {
        return Pin::query()->create([
            'device_hash' => hash('sha256', $message.$latitude),
            'message' => $message,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'expires_at' => now()->addHour(),
            ...$extra,
        ]);
    }
}
