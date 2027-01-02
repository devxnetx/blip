<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Device;
use App\Models\Pin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PartnerApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_docs_explain_the_bearer_token_and_the_filters(): void
    {
        $this->get('/api')
            ->assertOk()
            ->assertSee('Authorization: Bearer', false)
            ->assertSee('Пиши ни', false)
            ->assertSee(route('contact'), false)
            ->assertSee('/api/v1/events', false)
            ->assertSee('city')
            ->assertSee('type')
            ->assertSee('time=now', false)
            ->assertSee('sofiia')
            ->assertSee('Търся');
    }

    public function test_events_require_a_bearer_token_and_honor_the_filters(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-27 12:00:00', 'Europe/Sofia'));

        try {
            $this->getJson('/api/v1/events')->assertUnauthorized();
            $this->withToken('kst_not-a-real-key')->getJson('/api/v1/events')->assertUnauthorized();

            [$key, $token] = ApiKey::issue('Радио');

            $running = $this->event('Вече свири', 42.4258, 25.6345, 'other', now()->subHour(), now()->addHours(2));
            $soon = $this->event('Довечера', 42.426, 25.635, 'other', now()->addHours(2), now()->addHours(5));
            $later = $this->event('След шест дни', 42.427, 25.636, 'free', now()->addDays(6), now()->addDays(6)->addHours(3));
            $sofia = $this->event('София довечера', 42.6977, 23.3219, 'other', now()->addHours(3), now()->addHours(6));
            $this->event('Бележка', 42.4258, 25.6345, 'other', null, now()->addHour());

            $this->withToken($token)->getJson('/api/v1/cities')
                ->assertOk()
                ->assertJsonFragment(['slug' => 'stara-zagora', 'name' => 'Стара Загора']);

            $this->withToken($token)->getJson('/api/v1/types')
                ->assertOk()
                ->assertJsonFragment(['slug' => 'other', 'name' => 'Друго']);

            $this->withToken($token)->getJson('/api/v1/times')
                ->assertOk()
                ->assertJsonFragment(['id' => '4d', 'name' => 'Тия дни']);

            $now = $this->withToken($token)->getJson('/api/v1/events?time=now&city=stara-zagora')
                ->assertOk()
                ->json('data');
            $this->assertSame([$running->id], array_column($now, 'id'));

            $four = $this->withToken($token)->getJson('/api/v1/events?time=4d&city=stara-zagora&type=other')
                ->assertOk()
                ->json('data');
            $this->assertEqualsCanonicalizing([$running->id, $soon->id], array_column($four, 'id'));

            $ten = $this->withToken($token)->getJson('/api/v1/events?time=10d&city=stara-zagora&type=free')
                ->assertOk()
                ->json('data');
            $this->assertSame([$later->id], array_column($ten, 'id'));

            $all = $this->withToken($token)->getJson('/api/v1/events?city=sofiia')
                ->assertOk()
                ->json('data');
            $this->assertSame([$sofia->id], array_column($all, 'id'));
            $this->assertSame('София довечера', $all[0]['title']);
            $this->assertSame('sofiia', $all[0]['city']);

            $ids = fn (string $query): array => array_column($this->withToken($token)->getJson('/api/v1/events?'.$query)->assertOk()->json('data'), 'id');
            // 27 November 2026 is a Friday.
            $this->assertSame([], $ids('time=weekend'));
            $this->assertSame([$later->id], $ids('from=2026-12-03&to=2026-12-03'));
            $this->assertSame([$running->id, $soon->id, $sofia->id], $ids('to=2026-11-27'));
            $this->assertSame([$soon->id, $sofia->id], $ids('q='.urlencode('ДОВЕЧЕРА')));
            $this->assertSame([], $ids('q='.urlencode('100%')));
            $this->assertSame([$sofia->id], $ids('latitude=42.7&longitude=23.32&radius=2'));
            $this->withToken($token)->getJson('/api/v1/events?limit=3')->assertOk()
                ->assertJsonPath('total', 4)->assertJsonPath('pages', 2)->assertJsonPath('next', 2);
            $this->withToken($token)->getJson('/api/v1/events/'.$soon->id)->assertOk()->assertJsonPath('data.title', 'Довечера');
            $this->withToken($token)->getJson('/api/v1/events/999999')->assertNotFound()->assertJsonPath('message', 'This event is over or does not exist.');
            $this->withToken($token)->getJson('/api/v1/events?from=2026-12-03&to=2026-12-01')->assertStatus(422);
            $this->withToken($token)->getJson('/api/v1/events?latitude=42.7')->assertStatus(422);

            $this->withToken($token)->getJson('/api/v1/events?city=nowhere')->assertStatus(422);
            $this->withToken($token)->getJson('/api/v1/events?type=nope')->assertStatus(422);

            $key->revoke();
            $this->withToken($token)->getJson('/api/v1/events')->assertUnauthorized();

            $this->getJson('/api/pins/latest')->assertOk();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_notes_from_people_are_not_given_to_partners(): void
    {
        [, $token] = ApiKey::issue('Радио');
        $admin = User::query()->where('name', 'devxnetx')->firstOrFail();

        $imported = $this->event('Концерт', 42.6977, 23.3219, 'other', now()->addHour(), now()->addHours(3));
        $staff = $this->event('Пин от екипа', 42.6977, 23.3219, 'other', now()->addHours(2), now()->addHours(4));
        $staff->update(['source' => null, 'external_id' => null, 'device_hash' => Device::hashForAdmin($admin->id)]);
        $note = $this->event('Среща у нас', 42.6977, 23.3219, 'other', now()->addHour(), now()->addHours(3));
        $note->update(['source' => null, 'external_id' => null]);

        $this->assertSame([$imported->id, $staff->id], array_column($this->withToken($token)->getJson('/api/v1/events')->assertOk()->json('data'), 'id'));
        $this->withToken($token)->getJson('/api/v1/events?q='.urlencode('Среща'))->assertOk()->assertJsonPath('total', 0);
        $this->withToken($token)->getJson('/api/v1/events/'.$staff->id)->assertOk();
        $this->withToken($token)->getJson('/api/v1/events/'.$note->id)->assertNotFound();
    }

    public function test_search_reads_signs_as_text_and_ignores_empty_words(): void
    {
        [, $token] = ApiKey::issue('Радио');
        $percent = $this->event('Намаление 50% за_всички', 42.6977, 23.3219, 'other', now()->addHour(), now()->addHours(3));
        $slash = $this->event('Рок\\Метъл вечер', 42.6977, 23.3219, 'other', now()->addHours(2), now()->addHours(3));
        $ids = fn (string $q): array => array_column($this->withToken($token)->getJson('/api/v1/events?q='.rawurlencode($q))->assertOk()->json('data'), 'id');

        $this->assertSame([$percent->id], $ids('50%'));
        $this->assertSame([$percent->id], $ids('за_'));
        $this->assertSame([$slash->id], $ids('рок\\'));
        $this->assertSame([$percent->id, $slash->id], $ids('   '));
    }

    public function test_a_place_search_leaves_out_far_pins_in_the_database(): void
    {
        [, $token] = ApiKey::issue('Радио');
        // 9.9 km north, 9.9 km east and 10.1 km north of the centre of Sofia.
        $north = $this->event('Север', 42.6977 + 9.9 / 111.195, 23.3219, 'other', now()->addHour(), now()->addHours(3));
        $east = $this->event('Изток', 42.6977, 23.3219 + 9.9 / (111.195 * cos(deg2rad(42.6977))), 'other', now()->addHours(2), now()->addHours(3));
        $this->event('Извън кръга', 42.6977 + 10.1 / 111.195, 23.3219, 'other', now()->addHour(), now()->addHours(3));
        $this->event('Варна', 43.2141, 27.9147, 'other', now()->addHour(), now()->addHours(3));

        $loaded = 0;
        Pin::retrieved(function () use (&$loaded): void {
            $loaded++;
        });
        $found = $this->withToken($token)->getJson('/api/v1/events?latitude=42.6977&longitude=23.3219&radius=10')->assertOk()->json('data');

        $this->assertSame([$north->id, $east->id], array_column($found, 'id'));
        $this->assertLessThanOrEqual(3, $loaded);
    }

    public function test_an_admin_can_issue_a_key_once(): void
    {
        $admin = User::query()->where('name', 'devxnetx')->firstOrFail();

        $this->get('/admin/api-keys')->assertRedirect('/admin/login');

        $created = $this->actingAs($admin)->post('/admin/api-keys', ['name' => 'Радио']);
        $created->assertRedirect('/admin/api-keys');
        $token = session('api_token');
        $this->assertIsString($token);
        $this->assertStringStartsWith('kst_', $token);

        $this->actingAs($admin)->get('/admin/api-keys')
            ->assertOk()
            ->assertSee($token, false)
            ->assertSee('Радио');

        $this->actingAs($admin)->get('/admin/api-keys')
            ->assertOk()
            ->assertSee(substr($token, 0, 12), false)
            ->assertDontSee($token, false);

        $id = ApiKey::query()->where('name', 'Радио')->value('id');
        $this->actingAs($admin)->post('/admin/api-keys/'.$id.'/revoke')->assertRedirect('/admin/api-keys');
        $this->withToken($token)->getJson('/api/v1/cities')->assertUnauthorized();
    }

    private function event(string $title, float $latitude, float $longitude, string $type, ?Carbon $starts, Carbon $ends): Pin
    {
        return Pin::query()->create([
            'device_hash' => hash('sha256', $title),
            'source' => 'bilet',
            'external_id' => $title,
            'message' => $title,
            'category' => $type,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'kind' => $starts === null ? Pin::KIND_NORMAL : Pin::KIND_UPCOMING,
            'starts_at' => $starts,
            'expires_at' => $ends,
        ]);
    }
}
