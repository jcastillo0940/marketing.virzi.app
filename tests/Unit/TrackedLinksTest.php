<?php

namespace Tests\Unit;

use App\Domain\Campaigns\TrackedLinks;
use PHPUnit\Framework\TestCase;

class TrackedLinksTest extends TestCase
{
    public function test_extracts_distinct_https_links_from_the_body_in_order(): void
    {
        $html = '<html><head><a href="https://head.example.test">x</a></head><body>'
            .'<a href="https://wa.me/507?text=Hola&amp;x=1">A</a>'
            .'<a class="btn" href="https://supercarnes.com">B</a>'
            .'<a href="https://wa.me/507?text=Hola&amp;x=1">A otra vez</a>'
            .'<a href="http://inseguro.example.test">C</a><a href="mailto:a@b.test">D</a></body></html>';

        $this->assertSame(['https://wa.me/507?text=Hola&x=1', 'https://supercarnes.com'], (new TrackedLinks)->extract($html));
    }

    public function test_rewrites_each_link_to_its_tracking_index_and_resolves_it_back(): void
    {
        $links = new TrackedLinks;
        $html = '<body><a href="https://a.example.test/one">1</a><a href=\'https://b.example.test\'>2</a>'
            .'<a href="https://a.example.test/one">1b</a></body>';

        $rewritten = $links->rewrite($html, 'https://app.test/t/click/TOKEN');

        $this->assertStringContainsString('href="https://app.test/t/click/TOKEN?l=0">1<', $rewritten);
        $this->assertStringContainsString("href='https://app.test/t/click/TOKEN?l=1'>2<", $rewritten);
        $this->assertStringContainsString('href="https://app.test/t/click/TOKEN?l=0">1b<', $rewritten);
        $this->assertStringNotContainsString('a.example.test', $rewritten);
        $this->assertSame('https://b.example.test', $links->destination($html, 1));
        $this->assertNull($links->destination($html, 5));
    }
}
