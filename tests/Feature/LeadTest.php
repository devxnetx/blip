<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Support\MailHtml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LeadTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_open_leads(): void
    {
        $this->get('/admin/leads')->assertRedirect('/admin/login');
    }

    public function test_an_admin_adds_a_lead_with_only_name_and_email(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/admin/leads', [
                'name' => 'Галин',
                'email' => 'galin@example.com',
            ])
            ->assertRedirect('/admin/leads');

        $this->assertDatabaseHas('leads', [
            'name' => 'Галин',
            'email' => 'galin@example.com',
            'phone' => null,
            'website' => null,
        ]);
    }

    public function test_a_lead_needs_an_email(): void
    {
        $this->actingAs(User::factory()->create())
            ->from('/admin/leads/create')
            ->post('/admin/leads', [
                'name' => 'Галин',
            ])
            ->assertRedirect('/admin/leads/create')
            ->assertSessionHasErrors('email');
    }

    public function test_an_admin_can_keep_a_photo_on_the_lead(): void
    {
        Storage::fake('public');

        $this->actingAs(User::factory()->create())
            ->post('/admin/leads', [
                'name' => 'Галин',
                'email' => 'galin@example.com',
                'phone' => '0888 123 456',
                'website' => 'https://galin.example',
                'socials' => 'instagram.com/galin',
                'info' => 'Пее в събота.',
                'image' => UploadedFile::fake()->image('face.jpg'),
            ])
            ->assertRedirect('/admin/leads');

        $lead = Lead::query()->firstOrFail();
        $this->assertNotNull($lead->image_path);
        Storage::disk('public')->assertExists($lead->image_path);
        $this->assertStringStartsWith('leads/', $lead->image_path);
    }

    public function test_bcc_mail_uses_the_kostaa_template_and_hides_the_other_address(): void
    {
        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 'email_1']),
        ]);
        config(['services.resend.key' => 'test-key']);

        $admin = User::factory()->create(['email' => 'devxnetx@gmail.com']);
        $first = Lead::query()->create(['name' => 'Ана', 'email' => 'ana@example.com']);
        $second = Lead::query()->create(['name' => 'Борис', 'email' => 'boris@example.com']);

        $this->actingAs($admin)
            ->post('/admin/leads/send', [
                'bcc' => [$first->id, $second->id],
                'subject' => 'Събота',
                'body' => '<p>Елате.</p><script>alert(1)</script>',
            ])
            ->assertRedirect('/admin/leads');

        Http::assertSent(function ($request) {
            $data = $request->data();

            return $request->url() === 'https://api.resend.com/emails'
                && $data['to'] === ['devxnetx@gmail.com']
                && $data['bcc'] === ['ana@example.com', 'boris@example.com']
                && ! array_key_exists('cc', $data)
                && $data['subject'] === 'Събота'
                && str_contains($data['html'], 'Kostaa')
                && str_contains($data['html'], 'logo-h-256.png')
                && str_contains($data['html'], 'Елате.')
                && str_contains($data['html'], 'kostaa.space')
                && ! str_contains($data['html'], 'alert');
        });
    }

    public function test_the_send_form_shows_receiver_subject_and_logo(): void
    {
        Lead::query()->create(['name' => 'Ана', 'email' => 'ana@example.com']);

        $this->actingAs(User::factory()->create())
            ->get('/admin/leads/send')
            ->assertOk()
            ->assertSee('data-pick="to"', false)
            ->assertSee('Тема')
            ->assertSee('brand/logo-h-256.png', false)
            ->assertSee('ana@example.com', false);
    }

    public function test_chosen_receivers_are_the_to_line(): void
    {
        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 'email_2']),
        ]);
        config(['services.resend.key' => 'test-key']);

        $admin = User::factory()->create(['email' => 'devxnetx@gmail.com']);
        $first = Lead::query()->create(['name' => 'Ана', 'email' => 'ana@example.com']);
        $second = Lead::query()->create(['name' => 'Борис', 'email' => 'boris@example.com']);

        $this->actingAs($admin)
            ->post('/admin/leads/send', [
                'to' => [$first->id],
                'cc' => [$second->id],
                'subject' => 'Събота',
                'body' => '<p>Елате.</p>',
            ])
            ->assertRedirect('/admin/leads');

        Http::assertSent(function ($request) {
            $data = $request->data();

            return $data['to'] === ['ana@example.com']
                && $data['cc'] === ['boris@example.com']
                && ! array_key_exists('bcc', $data)
                && $data['reply_to'] === 'devxnetx@gmail.com';
        });
    }

    public function test_one_person_cannot_be_both_cc_and_bcc(): void
    {
        Http::fake();
        config(['services.resend.key' => 'test-key']);
        $lead = Lead::query()->create(['name' => 'Ана', 'email' => 'ana@example.com']);

        $this->actingAs(User::factory()->create())
            ->from('/admin/leads/send')
            ->post('/admin/leads/send', [
                'cc' => [$lead->id],
                'bcc' => [$lead->id],
                'subject' => 'Събота',
                'body' => '<p>Елате.</p>',
            ])
            ->assertRedirect('/admin/leads/send')
            ->assertSessionHasErrors('to');

        Http::assertNothingSent();
    }

    public function test_the_editor_drops_scripts(): void
    {
        $clean = MailHtml::clean('<p onclick="nope()">Здравей</p><a href="javascript:alert(1)">линк</a><img src="https://kostaa.space/logo.png" alt="Kostaa">');

        $this->assertStringContainsString('Здравей', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringContainsString('https://kostaa.space/logo.png', $clean);
    }
}
