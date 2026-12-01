<?php

namespace App\Domain\Campaigns;

/**
 * Finds the HTTPS links of a compiled newsletter and rewrites them to the
 * click-tracking endpoint. Links are addressed by their position in the list of
 * distinct destinations, so a click can only ever redirect to a URL that is
 * already part of the approved campaign content.
 */
class TrackedLinks
{
    private const ANCHOR_HREF = '/(<a\b[^>]*?\bhref\s*=\s*)(["\'])(.*?)\2/is';

    private const MAX_LINKS = 100;

    /** @return list<string> */
    public function extract(string $html): array
    {
        $links = [];
        if (preg_match_all(self::ANCHOR_HREF, $this->body($html), $matches) === false) {
            return [];
        }

        foreach ($matches[3] as $raw) {
            $url = $this->decode($raw);
            if ($this->trackable($url) && ! in_array($url, $links, true)) {
                $links[] = $url;
                if (count($links) === self::MAX_LINKS) {
                    break;
                }
            }
        }

        return $links;
    }

    public function rewrite(string $html, string $clickUrl): string
    {
        $links = $this->extract($html);
        if ($links === []) {
            return $html;
        }

        $separator = str_contains($clickUrl, '?') ? '&' : '?';
        $rewritten = preg_replace_callback(self::ANCHOR_HREF, function (array $match) use ($links, $clickUrl, $separator): string {
            $index = array_search($this->decode($match[3]), $links, true);
            if ($index === false) {
                return $match[0];
            }

            return $match[1].$match[2].htmlspecialchars($clickUrl.$separator.'l='.$index, ENT_QUOTES).$match[2];
        }, $html);

        return $rewritten ?? $html;
    }

    public function destination(string $html, int $index): ?string
    {
        return $this->extract($html)[$index] ?? null;
    }

    private function body(string $html): string
    {
        return preg_match('/<body\b[^>]*>(.*)<\/body\s*>/is', $html, $match) === 1 ? $match[1] : $html;
    }

    private function decode(string $value): string
    {
        return trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function trackable(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https';
    }
}
