<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Pin;
use App\Services\DuplicateEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DuplicateEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_city_name_and_time_leave_one_pin_including_a_triple(): void
    {
        $start = Carbon::parse('2027-03-24 19:00:00', 'Europe/Sofia');
        $first = $this->event('bilet', 'igorrr', 'IGORRR live', $start, 42.70, 23.33);
        $second = $this->event('kupibileti', 'igorrr-kb', '  igorrr   LIVE ', $start->copy()->addSeconds(20), 42.69, 23.32);
        $third = $this->event('eventibg', 'igorrr-eb', 'Igorrr live', $start, 42.698, 23.322);
        $otherCity = $this->event('bilet', 'igorrr-plovdiv', 'IGORRR live', $start, 42.1354, 24.7453);
        $otherTime = $this->event('bilet', 'igorrr-later', 'IGORRR live', $start->copy()->addHour(), 42.70, 23.33);
        $phone = Pin::query()->create([
            'device_hash' => hash('sha256', 'phone'),
            'message' => 'IGORRR live',
            'kind' => Pin::KIND_UPCOMING,
            'latitude' => 42.70,
            'longitude' => 23.33,
            'starts_at' => $start,
            'duration_minutes' => 180,
            'expires_at' => $start->copy()->addHours(3),
        ]);

        $this->artisan('pins:collapse-duplicate-events')
            ->expectsOutputToContain('Kept '.$first->id)
            ->expectsOutputToContain('Hid 2 duplicate pins across 1 event.')
            ->assertSuccessful();

        $this->assertNull($first->fresh()->suppressed_at);
        $this->assertTrue($first->fresh()->expires_at->isFuture());
        $this->assertNotNull($second->fresh()->suppressed_at);
        $this->assertFalse($second->fresh()->expires_at->isFuture());
        $this->assertNotNull($third->fresh()->suppressed_at);
        $this->assertNull($otherCity->fresh()->suppressed_at);
        $this->assertNull($otherTime->fresh()->suppressed_at);
        $this->assertNull($phone->fresh()->suppressed_at);
    }

    public function test_a_placed_pin_with_a_photo_is_the_one_that_stays(): void
    {
        $start = Carbon::parse('2027-06-01 20:00:00', 'Europe/Sofia');
        $plain = $this->event('bilet', 'show', 'Вечер', $start, 42.70, 23.33);
        $photo = $this->event('kupibileti', 'show-photo', 'Вечер', $start, 42.69, 23.32, [
            'image_path' => 'pins/show.jpg',
        ]);
        $placed = $this->event('eventibg', 'show-placed', 'Вечер', $start, 42.698, 23.322, [
            'placed_manually' => true,
        ]);

        $this->artisan('pins:collapse-duplicate-events')->assertSuccessful();

        $this->assertNull($placed->fresh()->suppressed_at);
        $this->assertNotNull($plain->fresh()->suppressed_at);
        $this->assertNotNull($photo->fresh()->suppressed_at);
    }

    public function test_a_hidden_provider_does_not_replace_a_visible_pin(): void
    {
        $start = Carbon::parse('2027-06-02 20:00:00', 'Europe/Sofia');
        $hiddenHash = hash('sha256', 'kostaa-import:aktualnitenovini');
        Device::query()->create([
            'device_hash' => $hiddenHash,
            'label' => 'Актуалните новини',
            'pins_enabled' => false,
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);
        $hidden = $this->event('aktualnitenovini', 'news', 'Концерт', $start, 42.70, 23.33, [
            'device_hash' => $hiddenHash,
            'image_path' => 'pins/news.jpg',
            'placed_manually' => true,
        ]);
        $visible = $this->event('bilet', 'concert', 'Концерт', $start, 42.69, 23.32);

        $keeper = DuplicateEvents::keeper(
            collect([$hidden, $visible]),
            Device::query()->get()->keyBy('device_hash'),
        );

        $this->assertSame($visible->id, $keeper->id);
    }

    public function test_other_quotes_dashes_and_the_city_in_the_name_are_the_same_event(): void
    {
        $start = Carbon::parse('2027-01-30 11:00:00', 'Europe/Sofia');
        $facebook = $this->event('facebook', 'fb', '“ЗМЕЙОВА СВАТБА”- СТАРА ЗАГОРА', $start, 42.4245, 25.6294);
        $bilet = $this->event('bilet', 'bg', 'ЗМЕЙОВА СВАТБА - Стара Загора', $start, 42.4245, 25.6296);
        $latin = $this->event('eventibg', 'eb', 'Zmeiova svatba', $start->copy()->addMinutes(30), 42.4246, 25.6295);

        $this->assertSame([[$facebook->id, $bilet->id]], $this->hiddenTogether([$facebook, $bilet, $latin]));
    }

    public function test_one_festival_from_two_sources_an_hour_apart_is_one_event(): void
    {
        $start = Carbon::parse('2027-01-29 10:00:00', 'Europe/Sofia');
        $eventi = $this->event('eventibg', 'a', 'XXXIII Международен фестивал на маскарадните игри „Сурва“ – Перник 2027', $start, 42.6052, 23.0378, ['expires_at' => $start->copy()->addDays(3)]);
        $first = $this->event('facebook', 'b', 'XXXIII Международен фестивал на маскарадните игри "Сурва" 2027 г.', $start, 42.6110, 23.0400, ['expires_at' => $start->copy()->addDays(3)]);
        $second = $this->event('facebook', 'c', 'XXXIII Международен фестивал на маскарадните игри СУРВА ПЕРНИК 2027', $start->copy()->addHour(), 42.6052, 23.0378, ['expires_at' => $start->copy()->addDays(3)]);

        $this->assertCount(1, $this->hiddenTogether([$eventi, $first, $second]));
    }

    public function test_a_night_without_an_hour_gives_way_to_the_one_that_has_it(): void
    {
        $night = Carbon::parse('2027-02-05 00:00:00', 'Europe/Sofia');
        $unknown = $this->event('aktualnitenovini', 'a', 'Ирина Флорин', $night, 42.697, 23.322, ['image_path' => 'pins/a.jpg']);
        $known = $this->event('bilet', 'b', 'Ирина Флорин', $night->copy()->addHours(22), 42.690, 23.320);

        $this->artisan('pins:collapse-duplicate-events')->assertSuccessful();

        $this->assertNotNull($unknown->fresh()->suppressed_at);
        $this->assertNull($known->fresh()->suppressed_at);
    }

    public function test_a_name_inside_a_longer_one_counts_only_at_one_place_and_hour(): void
    {
        $start = Carbon::parse('2027-02-06 19:00:00', 'Europe/Sofia');
        $short = $this->event('bilet', 'a', 'Лешникотрошачката', $start, 42.6950, 23.3300);
        $long = $this->event('kupibileti', 'b', 'Балет „Лешникотрошачката“ | Софийска опера', $start, 42.6951, 23.3302);
        $elsewhere = $this->event('kupibileti', 'c', 'Лешникотрошачката на лед', $start, 42.6540, 23.3700);

        $this->assertSame([[$short->id, $long->id]], $this->hiddenTogether([$short, $long, $elsewhere]));
    }

    public function test_events_that_only_look_alike_all_stay(): void
    {
        $morning = Carbon::parse('2027-02-07 10:00:00', 'Europe/Sofia');
        $night = Carbon::parse('2026-12-31 22:30:00', 'Europe/Sofia');

        // Two shows of one play, for two ages, and the same two shows at another seller.
        $pairs = [
            $this->event('bilet', 'a1', 'Пепеляшка', $morning, 42.6970, 23.3300),
            $this->event('bilet', 'a2', 'Пепеляшка', $morning->copy()->addMinutes(90), 42.6970, 23.3300),
            $this->event('kupibileti', 'b1', 'Пепеляшка', $morning, 42.6970, 23.3300),
            $this->event('kupibileti', 'b2', 'Пепеляшка', $morning->copy()->addMinutes(90), 42.6970, 23.3300),
        ];
        $kids = $this->event('bilet', 'c1', 'Аз рисувам като ... Анри Матис - ателие за деца', $morning, 42.70, 23.32);
        $adults = $this->event('bilet', 'c2', 'Аз рисувам като ... Анри Матис - ателие за възрастни', $morning, 42.70, 23.32);
        $small = $this->event('bilet', 'd1', 'Главная Ёлка Ланжерона, для детей 6 - 10 лет', $morning, 42.71, 23.32);
        $big = $this->event('bilet', 'd2', 'Главная Ёлка Ланжерона, для детей 3 - 6 лет', $morning, 42.71, 23.32);
        $club = $this->event('bilet', 'e1', "Stochna New Year's EVE 2027", $night, 42.7050, 23.3240);
        $other = $this->event('kupibileti', 'e2', "Blender Club New Year's Eve 2027 @ Чистилището", $night, 42.7050, 23.3240);
        $hall = $this->event('bilet', 'f1', 'Новогодишен концерт', $morning, 42.6850, 23.3190);
        $theatre = $this->event('kupibileti', 'f2', 'Новогодишен концерт', $morning->copy()->addMinutes(30), 42.7200, 23.3500);

        $this->artisan('pins:collapse-duplicate-events')
            ->expectsOutputToContain('Hid 2 duplicate pins across 2 events.')
            ->assertSuccessful();

        $this->assertNull($pairs[0]->fresh()->suppressed_at);
        $this->assertNull($pairs[1]->fresh()->suppressed_at);

        foreach ([$kids, $adults, $small, $big, $club, $other, $hall, $theatre] as $pin) {
            $this->assertNull($pin->fresh()->suppressed_at, $pin->message);
        }
    }

    public function test_the_days_of_one_event_become_one_pin_and_stay_one_after_the_next_import(): void
    {
        $day = Carbon::parse('2027-02-24 12:30:00', 'Europe/Sofia');
        $pins = array_map(
            fn (int $index): Pin => $this->event('kupibileti', 'isu-6637'.$index, 'ISU Figure Skating Junior World Championships', $day->copy()->addDays($index), 42.6528, 23.3153),
            [0, 1, 2, 3],
        );
        $festival = [
            $this->event('kupibileti', 'exe-1', 'EXE Winter Festival Bansko 2027 – DAY 1', $day, 41.8262, 23.4788),
            $this->event('kupibileti', 'exe-2', 'EXE Winter Festival Bansko 2027 – DAY 2', $day->copy()->addDay(), 41.8262, 23.4788),
        ];
        $march = $this->event('kupibileti', 'isu-90001', 'ISU Figure Skating Junior World Championships', $day->copy()->addDays(20), 42.6528, 23.3153);

        $this->artisan('pins:collapse-duplicate-events')->assertSuccessful();

        $first = $pins[0]->fresh();
        $this->assertNull($first->suppressed_at);
        $this->assertSame('2027-02-24', $first->starts_at->toDateString());
        $this->assertSame('2027-02-27', $first->expires_at->toDateString());
        $this->assertSame([true, true, true], array_map(fn (Pin $pin): bool => $pin->fresh()->suppressed_at !== null, array_slice($pins, 1)));
        $this->assertSame('EXE Winter Festival Bansko 2027', $festival[0]->fresh()->message);
        $this->assertNotNull($festival[1]->fresh()->suppressed_at);
        $this->assertNull($march->fresh()->suppressed_at);

        // The page of the first day knows only the first day.
        $page = new \App\Services\KupiBileti\ParsedEvent('isu-66370', 'ISU', $day->copy(), $day->copy()->addHours(3), 'https://kupibileti.bg/events/isu-66370/', 'sport');
        \App\Services\EventRuns::widen($page, $first);
        $this->assertSame('2027-02-27', $page->endsAt->toDateString());
    }

    public function test_one_workshop_posted_twice_on_facebook_is_one_event(): void
    {
        $start = Carbon::parse('2027-01-23 10:00:00', 'Europe/Sofia');
        $one = $this->event('facebook', '1', 'Ателие Регенерация на клетката от Емоционална Интелигентност', $start, 42.4258, 25.6345);
        $two = $this->event('facebook', '2', 'Ателие практика Регенерация на клетката от Емоционална интелигентност', $start, 42.4258, 25.6345);
        $other = $this->event('facebook', '3', 'Семейни констелации', $start, 42.4258, 25.6345);

        $this->artisan('pins:collapse-duplicate-events')->assertSuccessful();

        $this->assertSame(1, Pin::query()->whereKey([$one->id, $two->id])->whereNull('suppressed_at')->count());
        $this->assertNull($other->fresh()->suppressed_at);
    }

    public function test_the_films_of_a_festival_and_the_dates_of_a_play_share_one_card(): void
    {
        $this->travelTo(Carbon::parse('2027-01-02 09:00', 'Europe/Sofia'));
        $at = fn (string $time): Carbon => Carbon::parse($time, 'Europe/Sofia');
        $films = [
            $this->event('facebook', '1', 'Водопроводчикът | МЕНАР 2027 | Стара Загора', $at('2027-01-16 16:00'), 42.4245, 25.6294),
            $this->event('facebook', '2', 'Кой е още жив? | МЕНАР 2027 | Стара Загора', $at('2027-01-19 18:00'), 42.4245, 25.6294),
            $this->event('facebook', '3', 'Последният турист | МЕНАР 2027 | Стара Загора', $at('2027-01-16 14:00'), 42.4245, 25.6294),
            $this->event('facebook', '4', 'МЕНАР филм фест 2027 | Стара Загора | 15-30 януари', $at('2027-01-15 18:00'), 42.4245, 25.6294),
        ];
        $play = [
            $this->event('bilet', '5', 'Хамлет', $at('2027-01-28 19:00'), 42.4245, 25.6294),
            $this->event('bilet', '6', 'Хамлет', $at('2027-02-17 19:00'), 42.4245, 25.6294),
        ];
        $alone = $this->event('facebook', '7', 'Не питай как | Стара Загора', $at('2027-01-29 19:00'), 42.4245, 25.6294);

        $this->artisan('pins:collapse-duplicate-events')->expectsOutputToContain('2 events are on more than one date.')->assertSuccessful();

        $keys = array_unique(array_map(fn (Pin $pin): ?string => $pin->fresh()->series_key, $films));
        $this->assertCount(1, $keys);
        $this->assertNotNull($keys[0]);
        $this->assertSame('МЕНАР 2027', $films[0]->fresh()->series_name);
        $this->assertSame($play[0]->fresh()->series_key, $play[1]->fresh()->series_key);
        $this->assertNotNull($play[0]->fresh()->series_key);
        $this->assertNull($alone->fresh()->series_key);
        $this->assertSame(0, Pin::query()->whereNotNull('suppressed_at')->count());

        $this->get('/pins/stara-zagora')->assertOk()->assertSee('3 събития')->assertSee('МЕНАР 2027')->assertSee('още 3 дати')->assertDontSee('<strong>Водопроводчикът', false);
        $this->assertSame(3, collect(\App\Support\MapCities::counts())->firstWhere('name', 'Стара Загора')['count']);
        $page = \App\Support\PinPage::path($films[0]->fresh(), \App\Support\PinPage::directory());
        $this->get($page)->assertOk()->assertSee('МЕНАР 2027, всички дати')->assertSee('Кой е още жив?');
    }

    public function test_a_ticket_for_another_country_is_not_put_in_bulgaria(): void
    {
        foreach (['Mihaela Marinova Live in Berlin', 'НОВОГОДИШНА ВЕЧЕР - Белград', 'Legion Run Athens 2027', 'Концерт в Лондон'] as $title) {
            $this->assertTrue(\App\Support\Abroad::named($title), $title);
        }

        foreach (['От Виена до Ню Йорк', 'Legion Run Bulgaria 2027', 'LEVSKI SOFIA - AC MILAN ULTRAS', 'Paris, Texas'] as $title) {
            $this->assertFalse(\App\Support\Abroad::named($title), $title);
        }
    }

    public function test_a_renamed_address_is_the_same_event(): void
    {
        $start = Carbon::parse('2027-02-10 19:00:00', 'Europe/Sofia');
        $old = $this->event('kupibileti', 'tango-strast-klasicheska-muzika-66454', 'Танго страст и класическа музика', $start, 42.6938, 23.3283);
        $new = $this->event('kupibileti', 'tango-strast-klasicheski-sazvuchia-66454', 'Танго страст и класически съзвучия', $start, 42.6938, 23.3283);

        $this->assertSame($new->id, \App\Services\EventRuns::renamed('kupibileti', 'tango-66454')?->id);
        $this->artisan('pins:collapse-duplicate-events')->assertSuccessful();
        $this->assertNotNull($old->fresh()->suppressed_at);
        $this->assertNull($new->fresh()->suppressed_at);
    }

    public function test_a_running_import_does_not_put_the_job_off(): void
    {
        $start = Carbon::parse('2027-06-03 20:00:00', 'Europe/Sofia');
        $this->event('bilet', 'one', 'Двубой', $start, 42.70, 23.33);
        $this->event('kupibileti', 'two', 'Двубой', $start, 42.69, 23.32);
        $lock = Cache::lock('pins-import-bilet', 60);
        $this->assertTrue($lock->get());

        try {
            $this->artisan('pins:collapse-duplicate-events')->assertSuccessful();
        } finally {
            $lock->release();
        }

        $this->assertSame(1, Pin::query()->whereNotNull('suppressed_at')->count());
    }

    public function test_collapse_runs_every_hour(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'pins:collapse-duplicate-events'));

        $this->assertNotNull($event);
        $this->assertSame('50 * * * *', $event->expression);
    }

    /**
     * @param  list<Pin>  $pins
     * @return list<list<int>>
     */
    private function hiddenTogether(array $pins): array
    {
        return array_map(
            fn ($group) => $group->pluck('id')->sort()->values()->take(2)->all(),
            DuplicateEvents::groups(collect($pins)),
        );
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function event(
        string $source,
        string $externalId,
        string $message,
        Carbon $start,
        float $latitude,
        float $longitude,
        array $extra = [],
    ): Pin {
        return Pin::query()->create(array_merge([
            'device_hash' => hash('sha256', 'kostaa-import:'.$source),
            'message' => $message,
            'kind' => Pin::KIND_UPCOMING,
            'category' => 'event',
            'latitude' => $latitude,
            'longitude' => $longitude,
            'starts_at' => $start->copy()->utc(),
            'duration_minutes' => 180,
            'expires_at' => $start->copy()->utc()->addHours(3),
            'source' => $source,
            'external_id' => $externalId,
            'source_url' => 'https://example.test/'.$externalId,
        ], $extra));
    }
}
