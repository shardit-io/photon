<?php

namespace Init\Photon\Profiles\Support;

class WebsiteProfileTree
{
    /**
     * @param array<string, mixed> $tree
     * @return array<string, mixed>
     */
    public static function normalize(array $tree): array
    {
        $normalized = [
            'pages' => is_array($tree['pages'] ?? null) ? $tree['pages'] : [],
            'site' => is_array($tree['site'] ?? null) ? $tree['site'] : [],
            'seo' => is_array($tree['seo'] ?? null) ? $tree['seo'] : [],
            'settings' => is_array($tree['settings'] ?? null) ? $tree['settings'] : [],
            'meta' => is_array($tree['meta'] ?? null) ? $tree['meta'] : [],
        ];

        foreach ($normalized['pages'] as $key => $page) {
            if (! is_string($key) || ! is_array($page)) {
                unset($normalized['pages'][$key]);
            }
        }

        ksort($normalized['pages']);
        ksort($normalized['site']);
        ksort($normalized['seo']);
        ksort($normalized['settings']);
        ksort($normalized['meta']);

        return $normalized;
    }

    /**
     * @param array<string, mixed> $tree
     */
    public static function hash(array $tree): string
    {
        return hash('sha256', json_encode(self::normalize($tree), JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, mixed> $tree
     * @return array<string, mixed>
     */
    public static function toTreeSnapshot(array $tree): array
    {
        return self::normalize($tree);
    }
}

