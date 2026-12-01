<?php

namespace Tests\Feature;

use App\Mail\NewsletterPreview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NewsletterContentBlocksTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_typed_content_blocks_and_mail_renders_them_escaped(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post('/newsletters', [
                'name' => 'Boletín', 'subject' => 'Novedades', 'heading' => 'Fallback', 'body' => 'Fallback',
                'content_blocks' => [
                    ['type' => 'heading', 'text' => '<script>alert(1)</script>'],
                    ['type' => 'paragraph', 'text' => 'Texto <b>literal</b>'],
                    ['type' => 'image', 'src' => 'https://cdn.example.test/banner.jpg', 'alt' => 'Oferta'],
                    ['type' => 'divider'],
                    ['type' => 'spacer', 'height' => 24],
                ],
            ])->assertRedirect();

        $newsletter = DB::table('newsletters')->first();
        $blocks = json_decode($newsletter->content_blocks, true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(5, $blocks);
        $mail = new NewsletterPreview('Asunto', 'Fallback', 'Fallback', null, contentBlocks: $blocks);
        $html = $mail->render();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('&lt;b&gt;literal&lt;/b&gt;', $html);
        $this->assertStringContainsString('https://cdn.example.test/banner.jpg', $html);
        $this->assertStringContainsString('Texto &lt;b&gt;literal&lt;/b&gt;', $html);
    }

    public function test_content_blocks_reject_unsafe_urls_unknown_types_and_oversized_layouts(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $this->actingAs($actor)->from('/newsletters')->post('/newsletters', [
            'name' => 'Inseguro', 'subject' => 'Asunto', 'heading' => 'Título', 'body' => 'Texto',
            'content_blocks' => [['type' => 'image', 'src' => 'javascript:alert(1)', 'alt' => 'X']],
        ])->assertSessionHasErrors('content_blocks.0.src');
        $this->post('/newsletters', [
            'name' => 'Inseguro', 'subject' => 'Asunto', 'heading' => 'Título', 'body' => 'Texto',
            'content_blocks' => [['type' => 'raw_html', 'html' => '<script>x</script>']],
        ])->assertSessionHasErrors('content_blocks.0.type');
        $this->post('/newsletters', [
            'name' => 'Demasiados bloques', 'subject' => 'Asunto', 'heading' => 'Título', 'body' => 'Texto',
            'content_blocks' => array_fill(0, 31, ['type' => 'divider']),
        ])->assertSessionHasErrors('content_blocks');
        $this->assertDatabaseCount('newsletters', 0);
    }

    public function test_mjml_draft_is_compiled_on_the_server_and_stores_plain_text(): void
    {
        $source = '<mjml><mj-body><mj-section><mj-column><mj-text>Oferta Panamá</mj-text>'
            .'<mj-button href="https://example.test/oferta">Comprar</mj-button></mj-column></mj-section></mj-body></mjml>';

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post('/newsletters', [
                'name' => 'Oferta MJML', 'subject' => 'Oferta', 'heading' => '', 'body' => '',
                'mjml_source' => $source,
            ])->assertSessionHasNoErrors()->assertRedirect();

        $newsletter = DB::table('newsletters')->first();
        $this->assertSame($source, $newsletter->mjml_source);
        $this->assertStringContainsString('<table', $newsletter->compiled_html);
        $this->assertStringContainsString('Oferta Panamá', $newsletter->plain_text);
        $this->assertStringContainsString('https://example.test/oferta', $newsletter->plain_text);
        $this->assertNull($newsletter->content_blocks);
    }

    public function test_mjml_draft_rejects_raw_html_without_saving(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from('/newsletters')->post('/newsletters', [
                'name' => 'Oferta insegura', 'subject' => 'Oferta', 'heading' => '', 'body' => '',
                'mjml_source' => '<mjml><mj-body><mj-raw><script>alert(1)</script></mj-raw></mj-body></mjml>',
            ])->assertSessionHasErrors('mjml_source');

        $this->assertDatabaseCount('newsletters', 0);
    }

    public function test_mjml_template_is_compiled_and_applied_to_a_draft(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $this->actingAs($actor)->post('/newsletters', [
            'name' => 'Borrador', 'subject' => 'Original', 'heading' => 'Título', 'body' => 'Texto',
        ])->assertRedirect();
        $newsletter = DB::table('newsletters')->first();
        $source = '<mjml><mj-body><mj-section><mj-column><mj-text>Plantilla</mj-text></mj-column></mj-section></mj-body></mjml>';

        $this->post('/templates', [
            'name' => 'Diseño reutilizable', 'subject' => 'Plantilla MJML', 'heading' => '', 'body' => '',
            'mjml_source' => $source,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $template = DB::table('newsletter_templates')->first();
        $this->assertNotNull($template->compiled_html);
        $this->post("/templates/{$template->id}/apply/{$newsletter->id}")->assertRedirect();

        $updated = DB::table('newsletters')->where('id', $newsletter->id)->first();
        $this->assertSame($source, $updated->mjml_source);
        $this->assertSame('Plantilla MJML', $updated->subject);
        $this->assertStringContainsString('Plantilla', $updated->plain_text);
    }
}
