<?php

namespace App\Domain\Campaigns;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

class MjmlCompiler
{
    private const MAX_SOURCE_BYTES = 150_000;

    private const MAX_NODES = 500;

    /** @var list<string> */
    private const COMPONENTS = [
        'mjml', 'mj-head', 'mj-title', 'mj-preview', 'mj-attributes', 'mj-all', 'mj-body',
        'mj-section', 'mj-column', 'mj-group', 'mj-text', 'mj-image', 'mj-button', 'mj-divider',
        'mj-spacer', 'mj-social', 'mj-social-element', 'mj-wrapper', 'mj-navbar', 'mj-navbar-link',
        'mj-hero', 'mj-table', 'mj-breakpoint', 'mj-class',
    ];

    /** @var list<string> */
    private const INLINE_HTML = ['a', 'b', 'strong', 'i', 'em', 'u', 'span', 'br', 'p', 'ul', 'ol', 'li'];

    /**
     * @return array{html: string, text: string}
     */
    public function compile(string $source): array
    {
        if (strlen($source) > self::MAX_SOURCE_BYTES || trim($source) === ''
            || preg_match('/<!\s*(?:DOCTYPE|ENTITY)|<\s*mj-(?:raw|include|style|font|html-attributes)\b/i', $source) === 1) {
            $this->invalid('El contenido MJML excede el límite o contiene componentes no permitidos.');
        }

        $root = $this->parseAndValidate($source);
        if ($root->tagName !== 'mjml') {
            $this->invalid('El documento debe iniciar con un elemento mjml.');
        }

        $process = new Process([
            (string) config('campaigns.mjml_node_binary', 'node'),
            base_path('tools/mjml/compile.mjs'),
        ], base_path('tools/mjml'), ['NODE_OPTIONS' => '--max-old-space-size=128']);
        $process->setTimeout(15);
        $process->setIdleTimeout(10);
        $process->setInput(json_encode(['source' => $source], JSON_THROW_ON_ERROR));

        try {
            $process->mustRun();
            $compiled = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            $this->invalid('No se pudo compilar el contenido. Revisa los bloques y enlaces del editor.');
        }

        $html = $compiled['html'] ?? null;
        if (! is_string($html) || $html === '' || strlen($html) > 1_000_000) {
            $this->invalid('El resultado compilado no es válido o supera el límite permitido.');
        }

        return ['html' => $html, 'text' => $this->toPlainText($html)];
    }

    private function parseAndValidate(string $source): DOMElement
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->resolveExternals = false;
        $document->substituteEntities = false;
        $loaded = $document->loadXML($source, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || ! $document->documentElement instanceof DOMElement) {
            $this->invalid('El contenido no es un documento MJML válido.');
        }

        $nodes = 0;
        $this->walk($document->documentElement, false, $nodes);

        return $document->documentElement;
    }

    private function walk(DOMNode $node, bool $insideText, int &$nodes): void
    {
        if (++$nodes > self::MAX_NODES) {
            $this->invalid('El diseño supera el límite de bloques permitidos.');
        }

        if ($node instanceof DOMElement) {
            $tag = strtolower($node->tagName);
            $allowed = $insideText ? self::INLINE_HTML : self::COMPONENTS;
            if (! in_array($tag, $allowed, true)) {
                $this->invalid('El diseño contiene un elemento que no está disponible en el editor.');
            }

            $insideText = $insideText || $tag === 'mj-text';
            foreach ($node->attributes as $attribute) {
                $name = strtolower($attribute->name);
                $value = trim($attribute->value);
                if (str_starts_with($name, 'on') || in_array($name, ['style', 'srcdoc', 'path'], true)
                    || preg_match('/(?:javascript\s*:|data\s*:|vbscript\s*:|expression\s*\(|url\s*\(|@import)/i', $value) === 1) {
                    $this->invalid('El diseño contiene un atributo o estilo no permitido.');
                }

                if ((in_array($name, ['href', 'src'], true) || str_ends_with($name, '-url'))
                    && ! $this->isAllowedUrl($value)) {
                    $this->invalid('Los enlaces e imágenes deben usar HTTPS.');
                }
            }
        } elseif (! in_array($node->nodeType, [XML_TEXT_NODE, XML_CDATA_SECTION_NODE, XML_COMMENT_NODE], true)) {
            $this->invalid('El documento contiene una estructura no permitida.');
        }

        foreach ($node->childNodes as $child) {
            $this->walk($child, $insideText, $nodes);
        }
    }

    private function isAllowedUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($scheme === 'https') {
            return true;
        }

        if (! app()->environment('local', 'testing') || $scheme !== 'http') {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return in_array($host, ['localhost', '127.0.0.1'], true) && $host === $appHost;
    }

    private function toPlainText(string $html): string
    {
        $html = preg_replace_callback(
            '/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is',
            static fn (array $match): string => strip_tags($match[2]).' ('.$match[1].')',
            $html,
        ) ?? $html;
        $text = preg_replace('/<\/(?:p|h[1-6]|div|tr|table|li)>|<br\s*\/?\s*>/i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\t ]+/', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['mjml_source' => $message]);
    }
}
