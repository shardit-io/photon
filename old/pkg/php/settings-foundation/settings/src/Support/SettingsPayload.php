<?php

declare(strict_types=1);

namespace Init\Settings\Support;

use Illuminate\Support\Str;

final class SettingsPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function defaults(?array $fallbackLocales = null): array
    {
        return [
            'design' => self::normalizeDesign([]),
            'interactionSurfaces' => self::normalizeInteractionSurfaces([]),
            'interactions' => self::normalizeInteractions([]),
            'componentLibrary' => self::normalizeComponentLibrary([]),
            'locales' => [
                'items' => self::normalizeLocales($fallbackLocales ?? self::fallbackLocales()),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function normalize(array $payload, ?array $fallbackLocales = null): array
    {
        return [
            'design' => self::normalizeDesign($payload['design'] ?? []),
            'interactionSurfaces' => self::normalizeInteractionSurfaces($payload['interactionSurfaces'] ?? []),
            'interactions' => self::normalizeInteractions($payload['interactions'] ?? []),
            'componentLibrary' => self::normalizeComponentLibrary($payload['componentLibrary'] ?? []),
            'locales' => [
                'items' => self::normalizeLocales($payload['locales']['items'] ?? [], $fallbackLocales),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function merge(array $base, array $overrides, ?array $fallbackLocales = null): array
    {
        $base = self::normalize($base, $fallbackLocales);
        $merged = $base;

        if (is_array($overrides['design'] ?? null)) {
            $merged['design'] = self::normalizeDesign(array_replace(
                $merged['design'],
                $overrides['design'],
            ));
        }

        if (is_array($overrides['interactionSurfaces'] ?? null)) {
            $merged['interactionSurfaces'] = self::normalizeInteractionSurfaces(array_replace_recursive(
                $merged['interactionSurfaces'],
                $overrides['interactionSurfaces'],
            ));
        }

        if (is_array($overrides['interactions'] ?? null)) {
            $merged['interactions'] = self::normalizeInteractions(array_replace_recursive(
                $merged['interactions'],
                $overrides['interactions'],
            ));
        }

        if (is_array($overrides['componentLibrary'] ?? null)) {
            $merged['componentLibrary'] = self::normalizeComponentLibrary(array_replace_recursive(
                $merged['componentLibrary'],
                $overrides['componentLibrary'],
            ));
        }

        if (is_array($overrides['locales']['items'] ?? null)) {
            $merged['locales'] = [
                'items' => self::normalizeLocales($overrides['locales']['items'], $fallbackLocales),
            ];
        }

        return $merged;
    }

    /**
     * @return array<int, array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}>
     */
    public static function normalizeLocales(mixed $items, ?array $fallbackLocales = null): array
    {
        $definitions = [];

        if (is_array($items)) {
            foreach ($items as $index => $definition) {
                if (! is_array($definition) && ! is_object($definition)) {
                    continue;
                }

                $code = Str::of((string) data_get($definition, 'code', ''))
                    ->trim()
                    ->lower()
                    ->replace('_', '-')
                    ->value();

                if ($code === '') {
                    continue;
                }

                $definitions[$code] = [
                    'code' => $code,
                    'label' => (string) data_get($definition, 'label', Str::upper($code)),
                    'status' => self::normalizeLocaleStatus((string) data_get($definition, 'status', LocaleRegistry::STATUS_ACTIVE)),
                    'isDefault' => (bool) data_get($definition, 'isDefault', data_get($definition, 'is_default', false)),
                    'sortOrder' => (int) data_get($definition, 'sortOrder', data_get($definition, 'sort_order', $index)),
                ];
            }
        }

        if ($definitions === []) {
            return $fallbackLocales ?? self::fallbackLocales();
        }

        $defaultCode = collect($definitions)
            ->firstWhere('isDefault', true)['code'] ?? array_key_first($definitions);

        foreach ($definitions as $code => &$definition) {
            $definition['isDefault'] = $code === $defaultCode;
            if ($definition['isDefault']) {
                $definition['status'] = LocaleRegistry::STATUS_ACTIVE;
            }
        }
        unset($definition);

        usort($definitions, static function (array $left, array $right): int {
            if ($left['isDefault'] !== $right['isDefault']) {
                return $right['isDefault'] <=> $left['isDefault'];
            }

            if ($left['sortOrder'] !== $right['sortOrder']) {
                return $left['sortOrder'] <=> $right['sortOrder'];
            }

            return $left['code'] <=> $right['code'];
        });

        return array_values($definitions);
    }

    /**
     * @return array<string, string>
     */
    public static function normalizeDesign(mixed $value): array
    {
        $normalized = [
            ...self::designDefaults(),
            ...array_filter(
                is_array($value) ? $value : [],
                static fn (mixed $candidate): bool => is_string($candidate),
            ),
        ];

        return $normalized === self::legacyDesignDefaults()
            ? self::designDefaults()
            : $normalized;
    }

    /**
     * @return array{instances: array<string, mixed>, intents: array<string, mixed>, toastTemplates: array<string, mixed>}
     */
    public static function normalizeInteractionSurfaces(mixed $value): array
    {
        return [
            'instances' => self::recordMap(is_array($value) ? ($value['instances'] ?? []) : []),
            'intents' => self::recordMap(is_array($value) ? ($value['intents'] ?? []) : []),
            'toastTemplates' => self::recordMap(is_array($value) ? ($value['toastTemplates'] ?? []) : []),
        ];
    }

    /**
     * @return array{actionInstances: array<string, mixed>, triggerBindings: array<string, mixed>, guardInstances: array<string, mixed>, policies: array<string, mixed>, canvasStageOverrides: array<string, mixed>}
     */
    public static function normalizeInteractions(mixed $value): array
    {
        return [
            'actionInstances' => self::recordMap(is_array($value) ? ($value['actionInstances'] ?? []) : []),
            'triggerBindings' => self::recordMap(is_array($value) ? ($value['triggerBindings'] ?? []) : []),
            'guardInstances' => self::recordMap(is_array($value) ? ($value['guardInstances'] ?? []) : []),
            'policies' => self::recordMap(is_array($value) ? ($value['policies'] ?? []) : []),
            'canvasStageOverrides' => self::recordMap(is_array($value) ? ($value['canvasStageOverrides'] ?? []) : []),
        ];
    }

    /**
     * @return array{items: array<string, mixed>}
     */
    public static function normalizeComponentLibrary(mixed $value): array
    {
        return [
            'items' => self::recordMap(is_array($value) ? ($value['items'] ?? []) : []),
        ];
    }

    /**
     * @return array<int, array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}>
     */
    public static function fallbackLocales(): array
    {
        $locales = ConfiguredLocaleCodes::from(
            config('translatable.locales', [config('app.locale', 'en')]),
            (string) config('translatable.locale_separator', '-'),
        );
        $items = [];
        $default = Str::of((string) config('app.fallback_locale', config('app.locale', 'en')))
            ->trim()
            ->lower()
            ->replace('_', '-')
            ->value();

        foreach ($locales as $index => $locale) {
            $code = Str::of((string) $locale)->trim()->lower()->replace('_', '-')->value();

            if ($code === '') {
                continue;
            }

            $items[] = [
                'code' => $code,
                'label' => Str::upper($code),
                'status' => LocaleRegistry::STATUS_ACTIVE,
                'isDefault' => $code === $default,
                'sortOrder' => (int) $index,
            ];
        }

        if ($items === []) {
            return [[
                'code' => $default === '' ? 'en' : $default,
                'label' => Str::upper($default === '' ? 'en' : $default),
                'status' => LocaleRegistry::STATUS_ACTIVE,
                'isDefault' => true,
                'sortOrder' => 0,
            ]];
        }

        return self::normalizeLocales($items);
    }

    /**
     * @return array<string, string>
     */
    private static function designDefaults(): array
    {
        return [
            'bodyFontFamily' => 'var(--font-display, ui-sans-serif), system-ui, sans-serif',
            'headingFontFamily' => 'var(--font-display, ui-sans-serif), system-ui, sans-serif',
            'backgroundColor' => '#081321',
            'surfaceColor' => '#0f1b2d',
            'textColor' => '#f8fbff',
            'mutedTextColor' => '#94a3b8',
            'accentColor' => '#14b8a6',
            'borderColor' => 'rgba(148, 163, 184, 0.18)',
            'siteMaxWidth' => '1280px',
            'pageGutter' => '24px',
            'sectionGap' => '32px',
            'radius' => '24px',
            'headerOffset' => '0px',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function legacyDesignDefaults(): array
    {
        return [
            'bodyFontFamily' => 'ui-sans-serif, system-ui, sans-serif',
            'headingFontFamily' => 'ui-sans-serif, system-ui, sans-serif',
            'backgroundColor' => '#f8fafc',
            'surfaceColor' => '#ffffff',
            'textColor' => '#0f172a',
            'mutedTextColor' => '#64748b',
            'accentColor' => '#0f766e',
            'borderColor' => '#dbe4ee',
            'siteMaxWidth' => '1280px',
            'pageGutter' => '24px',
            'sectionGap' => '32px',
            'radius' => '24px',
            'headerOffset' => '0px',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function recordMap(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_filter(
            $value,
            static fn (mixed $candidate, mixed $key): bool => is_string($key) && is_array($candidate),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private static function normalizeLocaleStatus(string $status): string
    {
        return in_array($status, [
            LocaleRegistry::STATUS_ACTIVE,
            LocaleRegistry::STATUS_DRAFT,
            LocaleRegistry::STATUS_INACTIVE,
        ], true) ? $status : LocaleRegistry::STATUS_ACTIVE;
    }
}
