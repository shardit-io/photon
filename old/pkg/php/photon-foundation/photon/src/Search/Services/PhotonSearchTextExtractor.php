<?php

namespace Init\Photon\Search\Services;

class PhotonSearchTextExtractor
{
    public function extract(mixed $value): ?string
    {
        if (is_string($value)) {
            return $this->normalizeString($value);
        }

        if (is_array($value) && $this->looksLikeStructuredRichText($value)) {
            return $this->normalizeString($this->extractRichTextNode($value));
        }

        return null;
    }

    public function buildSnippet(string $text, int $offset, int $length, int $radius = 56): string
    {
        $textLength = mb_strlen($text);

        if ($textLength <= ($radius * 2) + $length) {
            return $text;
        }

        $start = max(0, $offset - $radius);
        $end = min($textLength, $offset + $length + $radius);
        $prefix = $start > 0 ? '…' : '';
        $suffix = $end < $textLength ? '…' : '';

        return $prefix . mb_substr($text, $start, $end - $start) . $suffix;
    }

    /**
     * @param array<string, mixed>|array<int, mixed> $value
     */
    protected function looksLikeStructuredRichText(array $value): bool
    {
        if (isset($value['text']) && is_string($value['text'])) {
            return true;
        }

        return isset($value['type']) && is_string($value['type']);
    }

    /**
     * @param array<string, mixed>|array<int, mixed> $node
     */
    protected function extractRichTextNode(array $node): string
    {
        $segments = [];

        if (isset($node['text']) && is_string($node['text'])) {
            $segments[] = $node['text'];
        }

        $content = $node['content'] ?? null;

        if (is_array($content)) {
            foreach ($content as $child) {
                if (is_array($child)) {
                    $segments[] = $this->extractRichTextNode($child);
                }
            }
        }

        return implode(' ', array_filter($segments, static fn (mixed $segment): bool => is_string($segment) && trim($segment) !== ''));
    }

    protected function normalizeString(string $value): ?string
    {
        $decoded = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = preg_replace('/\s+/u', ' ', trim($decoded));

        return is_string($normalized) && $normalized !== ''
            ? $normalized
            : null;
    }
}
