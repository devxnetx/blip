<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_media_lists_the_icon_logo_and_banners(): void
    {
        $this->get('/history')->assertRedirect('/media');

        $this->get('/media')
            ->assertOk()
            ->assertSee('Медиа')
            ->assertSee('Икона')
            ->assertSee('Икона за приложение')
            ->assertSee('Лого')
            ->assertSee('Банери')
            ->assertSee('brand/icon.svg', false)
            ->assertSee('brand/favicon.png', false)
            ->assertDontSee('favicon.ico', false)
            ->assertSee('brand/icon-512.png', false)
            ->assertSee('brand/app-icon-1024.png', false)
            ->assertSee('brand/logo-stack-512.png', false)
            ->assertSee('brand/banner-og.png', false)
            ->assertSee('1200×630', false)
            ->assertSee('1080×1920', false)
            ->assertSee('href="'.route('media').'"', false)
            ->assertDontSee('Миналите събития ще са тук.');
    }

    public function test_the_guide_explains_pins_upcoming_events_and_filters(): void
    {
        $this->get('/how')
            ->assertOk()
            ->assertSee('<h1>Как работи Kostaa</h1>', false)
            ->assertSee('Предстоящо')
            ->assertSee('24 часа')
            ->assertSee('около 40 метра')
            ->assertSee('Вече имаш пин на това място.')
            ->assertSee('Видимо само за автора на пина')
            ->assertSee('Пет доклада')
            ->assertSee(route('pins'), false);
    }

    public function test_contact_shows_only_the_networks_that_have_an_address(): void
    {
        $this->get('/support')->assertRedirect('/');
        $this->get('/contact')->assertOk()->assertDontSee('Instagram')->assertSee('>Discord</a>', false);

        $admin = User::query()->where('name', 'ZenSorcerer')->firstOrFail();
        $this->actingAs($admin)->from('/admin/settings')->put('/admin/settings', [
            'import_days_ahead' => 40,
            'discord_live_every_hours' => 3,
            'discord_live_ahead_hours' => 3,
            'social_instagram' => 'https://instagram.com/kostaa.test',
        ])->assertRedirect('/admin/settings')->assertSessionHasNoErrors();

        $this->get('/contact')
            ->assertOk()
            ->assertSee('https://instagram.com/kostaa.test', false)
            ->assertDontSee('Facebook')
            ->assertSee('type="radio" name="reason"', false)
            ->assertSee('Колко е', false);
    }

    public function test_a_contact_message_is_stored_for_the_admin_to_read(): void
    {
        $this->get('/admin/contacts')->assertRedirect('/admin/login');

        $this->get('/contact')->assertOk();
        $check = session('contact_check');
        $this->assertIsArray($check);

        $this->from('/contact')->post('/contact', [
            'name' => '  ',
            'email' => 'not-an-email',
            'message' => '',
            'check' => $check['answer'],
            'check_token' => $check['token'],
        ])->assertRedirect('/contact')
            ->assertSessionHasErrors(['name', 'email', 'reason', 'message']);

        $this->assertSame(0, ContactMessage::query()->count());

        $this->post('/contact', [
            'name' => 'Ива',
            'email' => 'iva@example.com',
            'reason' => 'map',
            'message' => 'Картата не зарежда този пин.',
            'check' => $check['answer'],
            'check_token' => $check['token'],
            'company' => 'spam-bot',
        ])->assertRedirect('/contact');

        $this->assertSame(0, ContactMessage::query()->count());

        $this->from('/contact')->post('/contact', [
            'name' => 'Ива',
            'email' => 'iva@example.com',
            'reason' => 'map',
            'message' => 'Картата не зарежда този пин.',
            'check' => '0',
            'check_token' => $check['token'],
        ])->assertRedirect('/contact')
            ->assertSessionHasErrors('check');

        $this->assertSame(0, ContactMessage::query()->count());

        $this->post('/contact', [
            'name' => 'Ива',
            'email' => 'iva@example.com',
            'reason' => 'map',
            'message' => '<script>alert(1)</script> Картата не зарежда този пин.',
            'check' => $check['answer'],
            'check_token' => $check['token'],
        ])->assertRedirect('/contact')
            ->assertSessionHas('status');

        $stored = ContactMessage::query()->firstOrFail();
        $this->assertSame('Ива', $stored->name);
        $this->assertSame('map', $stored->reason);
        $this->assertNull($stored->read_at);

        $admin = User::query()->where('name', 'ZenSorcerer')->firstOrFail();

        $this->actingAs($admin)
            ->get('/admin/contacts')
            ->assertOk()
            ->assertSee('Съобщения')
            ->assertSee('Ива')
            ->assertSee('iva@example.com')
            ->assertSee('Нещо на картата')
            ->assertSee('Ново')
            ->assertSee('class="nav-count">1', false);

        $this->actingAs($admin)
            ->get('/admin/contacts/'.$stored->id)
            ->assertOk()
            ->assertSee('Нещо на картата')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; Картата не зарежда този пин.', false)
            ->assertDontSee('<script>alert(1)</script>', false);

        $stored->refresh();
        $this->assertNotNull($stored->read_at);

        $this->actingAs($admin)
            ->get('/admin/contacts')
            ->assertOk()
            ->assertSee('Прочетено')
            ->assertDontSee('class="nav-count"', false);

        $this->actingAs($admin)
            ->delete('/admin/contacts/'.$stored->id)
            ->assertRedirect('/admin/contacts');

        $this->assertSame(0, ContactMessage::query()->count());
    }
}
