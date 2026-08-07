<?php

declare(strict_types=1);

namespace Init\Publication\Support;

use Carbon\CarbonImmutable;
use Init\Settings\Support\TranslatableLocales;

final class PublicationPayload
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{
     *     primary_locale: string,
     *     locales: array<string, array{title: ?string, excerpt: ?string, content: mixed}>,
     *     meta: array<string, mixed>,
     *     published_at: ?string
     * }
     */
    public static function normalize(array $payload): array
    {
        $locales = self::normalizeLocales($payload);
        $primaryLocale = (string) ($payload['primary_locale'] ?? array_key_first($locales) ?? TranslatableLocales::primary());

        if (! array_key_exists($primaryLocale, $locales)) {
            $primaryLocale = (string) (array_key_first($locales) ?? TranslatableLocales::primary());
        }

        return [
            'primary_locale' => $primaryLocale,
            'locales' => $locales,
            'meta' => is_array($payload['meta'] ?? null) ? $payload['meta'] : [],
            'published_at' => self::normalizeDateTime($payload['published_at'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $changes
     * @return array{
     *     primary_locale: string,
     *     locales: array<string, array{title: ?string, excerpt: ?string, content: mixed}>,
     *     meta: array<string, mixed>,
     *     published_at: ?string
     * }
     */
    public static function merge(array $base, array $changes): array
    {
        $merged = self::normalize($base);
        $delta = self::normalize($changes);

        foreach ($delta['locales'] as $locale => $translation) {
            $merged['locales'][$locale] = array_replace(
                $merged['locales'][$locale] ?? [
                    'title' => null,
                    'excerpt' => null,
                    'content' => null,
                ],
                $translation,
            );
        }

        $merged['meta'] = array_replace_recursive($merged['meta'], $delta['meta']);

        if ($delta['published_at'] !== null || array_key_exists('published_at', $changes)) {
            $merged['published_at'] = $delta['published_at'];
        }

        if (($changes['primary_locale'] ?? null) !== null && isset($merged['locales'][$delta['primary_locale']])) {
            $merged['primary_locale'] = $delta['primary_locale'];
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, array{title: ?string, excerpt: ?string, content: mixed}>
     */
    public static function locales(?array $payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        return self::normalize($payload)['locales'];
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array{title: ?string, excerpt: ?string, content: mixed}
     */
    public static function translation(?array $payload, ?string $locale = null): array
    {
        if (! is_array($payload)) {
            return [
                'title' => null,
                'excerpt' => null,
                'content' => null,
            ];
        }

        $normalized = self::normalize($payload);
        $resolvedLocale = $locale ?? $normalized['primary_locale'];

        return $normalized['locales'][$resolvedLocale]
            ?? $normalized['locales'][$normalized['primary_locale']]
            ?? [
                'title' => null,
                'excerpt' => null,
                'content' => null,
            ];
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public static function title(?array $payload, ?string $locale = null): ?string
    {
        return self::translation($payload, $locale)['title'];
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public static function excerpt(?array $payload, ?string $locale = null): ?string
    {
        return self::translation($payload, $locale)['excerpt'];
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public static function content(?array $payload, ?string $locale = null): mixed
    {
        return self::translation($payload, $locale)['content'];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function assertProjectable(array $payload): void
    {
        $normalized = self::normalize($payload);

        if ($normalized['locales'] === []) {
            throw new \LogicException('Publication payload must include at least one localized translation.');
        }

        foreach ($normalized['locales'] as $locale => $translation) {
            if ($translation['title'] === null) {
                throw new \LogicException(sprintf(
                    'Publication payload requires a non-empty title for locale [%s].',
                    $locale,
                ));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, array{title: ?string, excerpt: ?string, content: mixed}>
     */
    private static function normalizeLocales(array $payload): array
    {
        $candidates = is_array($payload['locales'] ?? null)
            ? $payload['locales']
            : array_filter(
                $payload,
                static fn (mixed $value, mixed $key): bool => is_string($key) && is_array($value),
                ARRAY_FILTER_USE_BOTH,
            );

        $normalized = [];

        foreach ($candidates as $locale => $translation) {
            if (! is_string($locale) || ! is_array($translation)) {
                continue;
            }

            $normalized[$locale] = [
                'title' => self::nullableString($translation['title'] ?? null),
                'excerpt' => self::nullableString($translation['excerpt'] ?? null),
                'content' => $translation['content'] ?? null,
            ];
        }

        return $normalized;
    }

    private static function normalizeDateTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value)->toIso8601String();
        }

        return CarbonImmutable::parse((string) $value)->toIso8601String();
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }
}
