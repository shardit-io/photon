<?php

namespace Init\Publication\Support;

class RichContentTextExtractor
{
    /**
     * @param array<string, mixed>|array<int, mixed>|string|null $content
     */
    public static function extract(array|string|null $content): string
    {
        if (is_string($content)) {
            return trim($content);
        }

        if (! is_array($content)) {
            return '';
        }

        return trim(static::extractNode($content));
    }

    /**
     * @param array<string, mixed>|array<int, mixed> $node
     */
    protected static function extractNode(array $node): string
    {
        $segments = [];

        if (isset($node['text']) && is_string($node['text'])) {
            $segments[] = $node['text'];
        }

        $content = $node['content'] ?? null;

        if (is_array($content)) {
            foreach ($content as $child) {
                if (is_array($child)) {
                    $segments[] = static::extractNode($child);
                }
            }
        }

        return implode("\n", array_filter(
            array_map(static fn (mixed $value): string => trim((string) $value), $segments),
            static fn (string $value): bool => $value !== '',
        ));
    }
}
