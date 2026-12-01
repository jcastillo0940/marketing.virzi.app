<?php

namespace Tests\Feature;

use App\Mail\NewsletterPreview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NewsletterTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketing_can_save_a_draft_and_queue_a_local_preview(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $this->post('/newsletters', [
            'name' => 'Boletín QA',
            'subject' => 'Novedades',
            'preheader' => 'Ofertas para esta semana',
            'heading' => 'Hola',
            'body' => '<b>Texto</b>',
            'content_blocks' => [['type' => 'paragraph', 'text' => 'Texto estructurado QA']],
        ])->assertRedirect();
        $id = DB::table('newsletters')->value('id');
        $this->assertDatabaseHas('newsletters', ['id' => $id, 'subject' => 'Novedades']);
        $this->post("/newsletters/{$id}/test", ['email' => 'qa@example.com'])
            ->assertSessionHasErrors('email');
        Mail::assertNothingQueued();

        $this->post("/newsletters/{$id}/test", ['email' => 'qa@example.test'])
            ->assertRedirect("/newsletters/{$id}");
        Mail::assertQueued(NewsletterPreview::class, fn (NewsletterPreview $mail) => $mail->hasTo('qa@example.test')
            && str_contains($mail->render(), 'Ofertas para esta semana')
            && str_contains($mail->render(), 'Texto estructurado QA'));
        $this->assertStringContainsString('&lt;b&gt;Texto&lt;/b&gt;', (new NewsletterPreview('Novedades', 'Hola', '<b>Texto</b>', null))->render());
        $this->assertStringContainsString('&lt;b&gt;preheader&lt;/b&gt;', (new NewsletterPreview(
            'Novedades', 'Hola', 'Texto', null, preheader: '<b>preheader</b>'
        ))->render());
    }

    public function test_branch_role_cannot_edit_newsletters(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'branch']))
            ->post('/newsletters', ['name' => 'QA'])->assertForbidden();
    }

    public function test_marketing_can_create_and_apply_a_persisted_template_to_a_draft(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $this->post('/templates', [
            'name' => 'Boletín semanal',
            'subject' => 'Lo nuevo de esta semana',
            'preheader' => 'Resumen de la edición',
            'heading' => 'Novedades para ti',
            'body' => 'Revisa estas novedades.',
            'link_label' => 'Ver ofertas',
            'link_url' => 'https://example.test/ofertas',
            'content_blocks' => [
                ['type' => 'heading', 'text' => 'Bloque principal'],
                ['type' => 'paragraph', 'text' => 'Texto del bloque'],
            ],
        ])->assertRedirect('/newsletters');

        $templateId = DB::table('newsletter_templates')->value('id');
        $this->assertSame([
            ['type' => 'heading', 'text' => 'Bloque principal'],
            ['type' => 'paragraph', 'text' => 'Texto del bloque'],
        ], json_decode(DB::table('newsletter_templates')->where('id', $templateId)->value('content_blocks'), true, flags: JSON_THROW_ON_ERROR));
        $this->assertDatabaseHas('newsletter_templates', [
            'id' => $templateId,
            'name' => 'Boletín semanal',
            'subject' => 'Lo nuevo de esta semana',
            'preheader' => 'Resumen de la edición',
        ]);

        $this->post('/newsletters', [
            'name' => 'Edición de prueba', 'subject' => 'Asunto viejo',
            'heading' => 'Título viejo', 'body' => 'Texto viejo',
        ])->assertRedirect();
        $newsletterId = DB::table('newsletters')->value('id');

        $this->post("/templates/{$templateId}/apply/{$newsletterId}")->assertRedirect("/newsletters/{$newsletterId}");
        $this->assertDatabaseHas('newsletters', [
            'id' => $newsletterId,
            'subject' => 'Lo nuevo de esta semana',
            'preheader' => 'Resumen de la edición',
            'heading' => 'Novedades para ti',
            'body' => 'Revisa estas novedades.',
            'link_url' => 'https://example.test/ofertas',
            'link_label' => 'Ver ofertas',
            'content_blocks' => json_encode([
                ['type' => 'heading', 'text' => 'Bloque principal'],
                ['type' => 'paragraph', 'text' => 'Texto del bloque'],
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    public function test_template_routes_enforce_role_and_https_validation(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'branch']))
            ->post('/templates', [
                'name' => 'No autorizado', 'subject' => 'x', 'heading' => 'x', 'body' => 'x',
            ])->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->from('/newsletters')->post('/templates', [
                'name' => 'Insegura', 'subject' => 'Asunto', 'heading' => 'Título', 'body' => 'Texto',
                'link_label' => 'Abrir', 'link_url' => 'http://example.test',
            ])->assertSessionHasErrors('link_url');

        $this->assertDatabaseCount('newsletter_templates', 0);
    }

    public function test_template_cannot_change_content_when_an_execution_is_active(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        DB::table('newsletter_templates')->insert([
            'name' => 'Plantilla', 'subject' => 'Nuevo asunto', 'heading' => 'Nuevo título',
            'body' => 'Nuevo texto', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('newsletters')->insert([
            'name' => 'Campaña aprobada', 'subject' => 'Asunto aprobado', 'heading' => 'Título aprobado',
            'body' => 'Contenido aprobado', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $template = DB::table('newsletter_templates')->value('id');
        $newsletter = DB::table('newsletters')->value('id');
        $list = DB::table('lists')->insertGetId(['name' => 'QA']);
        $segment = DB::table('segments')->insertGetId(['name' => 'QA']);
        $version = DB::table('segment_versions')->insertGetId([
            'list_id' => $list,
            'segment_id' => $segment,
            'operator' => 'all',
            'version' => 1,
            'rules' => '[]',
            'created_at' => now(),
        ]);
        DB::table('newsletter_runs')->insert([
            'newsletter_id' => $newsletter,
            'segment_version_id' => $version,
            'status' => 'scheduled',
            'content' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post("/templates/{$template}/apply/{$newsletter}")
            ->assertSessionHasErrors('campaign');
        $this->assertDatabaseHas('newsletters', ['id' => $newsletter, 'subject' => 'Asunto aprobado']);
    }

    public function test_marketing_can_edit_and_delete_a_template_with_audit_records(): void
    {
        $actor = User::factory()->create(['role' => 'marketing']);
        $this->actingAs($actor);
        $this->post('/templates', [
            'name' => 'Plantilla original', 'subject' => 'Asunto', 'heading' => 'Título', 'body' => 'Texto',
        ])->assertRedirect('/newsletters');
        $id = DB::table('newsletter_templates')->value('id');

        $this->patch("/templates/{$id}", [
            'name' => 'Plantilla editada', 'subject' => 'Asunto actualizado', 'heading' => 'Título', 'body' => 'Texto',
        ])->assertRedirect('/newsletters');
        $this->assertDatabaseHas('newsletter_templates', ['id' => $id, 'name' => 'Plantilla editada']);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $actor->id, 'action' => 'newsletter_template.updated',
            'subject_type' => 'newsletter_template', 'subject_id' => $id,
        ]);
        DB::table('newsletters')->insert([
            'name' => 'Newsletter independiente', 'subject' => 'Asunto actualizado',
            'heading' => 'Título', 'body' => 'Texto', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $draftId = DB::table('newsletters')->value('id');

        $this->delete("/templates/{$id}")->assertRedirect('/newsletters');
        $this->assertDatabaseMissing('newsletter_templates', ['id' => $id]);
        $this->assertDatabaseHas('newsletters', ['id' => $draftId, 'subject' => 'Asunto actualizado']);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $actor->id, 'action' => 'newsletter_template.deleted',
            'subject_type' => 'newsletter_template', 'subject_id' => $id,
        ]);
    }
}
