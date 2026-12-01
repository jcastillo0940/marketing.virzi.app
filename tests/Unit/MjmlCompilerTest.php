<?php

namespace Tests\Unit;

use App\Domain\Campaigns\MjmlCompiler;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MjmlCompilerTest extends TestCase
{
    public function test_compiles_strict_mjml_into_responsive_html_and_plain_text(): void
    {
        $compiled = app(MjmlCompiler::class)->compile(<<<'MJML'
            <mjml><mj-head><mj-title>Oferta</mj-title></mj-head><mj-body><mj-section><mj-column>
            <mj-text>Hola Panamá</mj-text><mj-button href="https://example.test/oferta">Ver oferta</mj-button>
            </mj-column></mj-section></mj-body></mjml>
            MJML);

        $this->assertStringContainsString('<table', $compiled['html']);
        $this->assertStringNotContainsString('fonts.googleapis.com', $compiled['html']);
        $this->assertStringContainsString('Hola Panamá', $compiled['text']);
        $this->assertStringContainsString('https://example.test/oferta', $compiled['text']);
    }

    public function test_rejects_raw_html_include_and_arbitrary_style_components(): void
    {
        foreach ([
            '<mjml><mj-body><mj-raw><script>alert(1)</script></mj-raw></mj-body></mjml>',
            '<mjml><mj-body><mj-include path="/etc/passwd" /></mj-body></mjml>',
            '<mjml><mj-head><mj-style>body { background-image: url(https://evil.test/x) }</mj-style></mj-head><mj-body><mj-section><mj-column><mj-text>Hola</mj-text></mj-column></mj-section></mj-body></mjml>',
        ] as $source) {
            try {
                app(MjmlCompiler::class)->compile($source);
                $this->fail('Unsafe MJML components must be rejected.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_rejects_active_and_non_https_links(): void
    {
        foreach (['javascript:alert(1)', 'http://example.test'] as $url) {
            try {
                app(MjmlCompiler::class)->compile('<mjml><mj-body><mj-section><mj-column><mj-button href="'.$url.'">Open</mj-button></mj-column></mj-section></mj-body></mjml>');
                $this->fail('Only HTTPS email links are allowed.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_rejects_invalid_or_oversized_source(): void
    {
        foreach (['<html><script>alert(1)</script></html>', str_repeat(' ', 150_001)] as $source) {
            try {
                app(MjmlCompiler::class)->compile($source);
                $this->fail('Invalid MJML must be rejected.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }
}
