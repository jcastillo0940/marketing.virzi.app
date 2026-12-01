<?php

namespace Tests\Feature;

use App\Mail\NewsletterPreview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrganizationMailSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_organization_sender_and_postal_identity(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $this->actingAs($actor)->get('/settings/mail-identity')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('settings/MailIdentity')
                ->where('settings.sender_name', null)
                ->where('settings.sender_email', null)
                ->missing('settings.updated_by'));

        $this->patch('/settings/mail-identity', [
            'sender_name' => 'Super Carnes',
            'sender_email' => 'news@example.test',
            'reply_to_email' => 'servicio@example.test',
            'postal_address' => 'Ciudad de Panamá, Panamá',
        ])->assertRedirect('/settings/mail-identity');

        $this->assertDatabaseHas('organization_mail_settings', [
            'id' => 1,
            'sender_name' => 'Super Carnes',
            'sender_email' => 'news@example.test',
            'reply_to_email' => 'servicio@example.test',
            'postal_address' => 'Ciudad de Panamá, Panamá',
            'updated_by' => $actor->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $actor->id,
            'action' => 'mail_identity.updated',
            'subject_type' => 'organization_mail_settings',
            'subject_id' => 1,
        ]);
    }

    public function test_non_admin_cannot_read_or_change_organization_mail_identity(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->get('/settings/mail-identity')->assertForbidden();

        $this->patch('/settings/mail-identity', [
            'sender_name' => 'No autorizado',
            'sender_email' => 'no@example.test',
            'reply_to_email' => '',
            'postal_address' => '',
        ])->assertForbidden();
        $this->assertDatabaseCount('organization_mail_settings', 0);
    }

    public function test_sender_fields_are_validated_and_local_mail_uses_saved_identity_only_in_mailpit(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from('/settings/mail-identity')->patch('/settings/mail-identity', [
                'sender_name' => 'Super Carnes',
                'sender_email' => 'not-an-email',
                'reply_to_email' => 'also-invalid',
                'postal_address' => str_repeat('x', 501),
            ])->assertSessionHasErrors(['sender_email', 'reply_to_email', 'postal_address']);
        $this->assertDatabaseCount('organization_mail_settings', 0);

        DB::table('organization_mail_settings')->insert([
            'id' => 1,
            'sender_name' => 'Super Carnes',
            'sender_email' => 'news@example.test',
            'reply_to_email' => 'servicio@example.test',
            'postal_address' => '<script>alert(1)</script>',
            'updated_at' => now(),
        ]);
        $mail = new NewsletterPreview('Asunto', 'Título', 'Contenido', null);

        $this->assertSame('news@example.test', $mail->envelope()->from->address);
        $this->assertSame('Super Carnes', $mail->envelope()->from->name);
        $this->assertSame('servicio@example.test', $mail->envelope()->replyTo[0]->address);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $mail->render());
        $this->assertStringNotContainsString('<script>', $mail->render());
    }

    public function test_preflight_reports_unverified_sender_and_configured_postal_address_without_enabling_real_send(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $this->actingAs($actor)->patch('/settings/mail-identity', [
            'sender_name' => 'Super Carnes',
            'sender_email' => 'news@example.test',
            'reply_to_email' => 'servicio@example.test',
            'postal_address' => 'Ciudad de Panamá, Panamá',
        ])->assertRedirect();

        $newsletterId = DB::table('newsletters')->insertGetId([
            'name' => 'QA', 'subject' => 'Asunto', 'heading' => 'Título', 'body' => 'Texto',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson("/api/v1/campaigns/{$newsletterId}/preflight")
            ->assertOk()
            ->assertJsonPath('can_send_real', false)
            ->assertJsonPath('checks.5.status', 'warning')
            ->assertJsonPath('checks.7.status', 'ready');

        app()->detectEnvironment(fn (): string => 'production');
        $this->withSession(['_token' => 'test-csrf-token'])
            ->postJson("/api/v1/campaigns/{$newsletterId}/preflight", [], ['X-CSRF-TOKEN' => 'test-csrf-token'])
            ->assertOk()
            ->assertJsonPath('can_send_real', false)
            ->assertJsonPath('checks.5.status', 'blocked');
    }
}
