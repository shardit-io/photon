<?php

namespace Init\Settings\Support;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Enums\LocaleStatus;
use Init\Settings\Models\LocaleSetting;
use Init\Settings\Models\SettingsView;

class LocaleRegistry
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_DRAFT = 'draft';
    public const STATUS_INACTIVE = 'inactive';

    /**
     * @return array<int, array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}>
     */
    public function all(): array
    {
        if (class_exists(SettingsView::class) && Schema::hasTable('settings_views')) {
            $view = SettingsView::query()->find(Settings::DEFAULT_ID);

            if ($view !== null && is_array($view->payload)) {
                $rows = SettingsPayload::normalizeLocales(
                    $view->payload['locales']['items'] ?? [],
                    $this->fallbackDefinitions(),
                );

                $this->bootstrapApplicationLocales($rows);

                return $rows;
            }
        }

        if (! Schema::hasTable((new LocaleSetting())->getTable())) {
            return $this->fallbackDefinitions();
        }

        $rows = Cache::store($this->cacheStore())->rememberForever(
            $this->cacheKey(),
            function (): array {
                $items = LocaleSetting::query()
                    ->orderByDesc('is_default')
                    ->orderBy('sort_order')
                    ->orderBy('code')
                    ->get()
                    ->map(fn (LocaleSetting $locale): array => $this->toDefinition($locale))
                    ->all();

                return $items === [] ? $this->fallbackDefinitions() : $items;
            },
        );

        $this->bootstrapApplicationLocales($rows);

        return $rows;
    }

    /**
     * @return array<int, array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}>
     */
    public function editable(): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (array $locale): bool => in_array($locale['status'], [self::STATUS_ACTIVE, self::STATUS_DRAFT], true),
        ));
    }

    /**
     * @return array<int, array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}>
     */
    public function public(): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (array $locale): bool => $locale['status'] === self::STATUS_ACTIVE,
        ));
    }

    public function publicLocales(): array
    {
        return $this->public();
    }

    /**
     * @return array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}
     */
    public function default(): array
    {
        $default = collect($this->all())->firstWhere('isDefault', true);

        if (is_array($default)) {
            return $default;
        }

        $fallback = $this->fallbackDefinitions()[0] ?? [
            'code' => (string) config('app.locale', 'en'),
            'label' => (string) config('app.locale', 'en'),
            'status' => self::STATUS_ACTIVE,
            'isDefault' => true,
            'sortOrder' => 0,
        ];

        return $fallback;
    }

    /**
     * @return array<int, string>
     */
    public function editableCodes(): array
    {
        return array_values(array_map(
            static fn (array $locale): string => $locale['code'],
            $this->editable(),
        ));
    }

    /**
     * @return array<int, string>
     */
    public function publicCodes(): array
    {
        return array_values(array_map(
            static fn (array $locale): string => $locale['code'],
            $this->public(),
        ));
    }

    /**
     * @return array<string, string>
     */
    public function editableOptions(): array
    {
        return collect($this->editable())
            ->mapWithKeys(static fn (array $locale): array => [$locale['code'] => $locale['label']])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function publicOptions(): array
    {
        return collect($this->public())
            ->mapWithKeys(static fn (array $locale): array => [$locale['code'] => $locale['label']])
            ->all();
    }

    public function isEditable(string $code): bool
    {
        return collect($this->editable())->contains('code', $this->normalizeCode($code));
    }

    public function isPublic(string $code): bool
    {
        return collect($this->public())->contains('code', $this->normalizeCode($code));
    }

    public function find(string $code): ?array
    {
        return collect($this->all())->firstWhere('code', $this->normalizeCode($code));
    }

    public function replace(array $definitions): array
    {
        $normalized = $this->normalizeDefinitions($definitions);

        if (! Schema::hasTable((new LocaleSetting())->getTable())) {
            return $normalized;
        }

        DB::transaction(function () use ($normalized): void {
            LocaleSetting::query()->delete();

            if ($normalized === []) {
                return;
            }

            LocaleSetting::query()->insert(array_map(
                fn (array $definition): array => [
                    'code' => $definition['code'],
                    'label' => $definition['label'],
                    'status' => $definition['status'],
                    'is_default' => $definition['isDefault'],
                    'sort_order' => $definition['sortOrder'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                $normalized,
            ));
        });

        $this->flush();
        $this->bootstrapApplicationLocales($normalized);

        return $normalized;
    }

    /**
     * @return array<int, array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}>
     */
    public function fallbackDefinitions(): array
    {
        $configured = $this->configuredLocales();

        if ($configured === []) {
            $configured = [config('app.locale', 'en')];
        }

        $defaultCode = $this->normalizeCode((string) config('app.locale', $configured[0] ?? 'en'));

        $definitions = [];

        foreach ($configured as $index => $code) {
            $normalizedCode = $this->normalizeCode((string) $code);

            if ($normalizedCode === '') {
                continue;
            }

            $definitions[] = [
                'code' => $normalizedCode,
                'label' => $normalizedCode,
                'status' => self::STATUS_ACTIVE,
                'isDefault' => $normalizedCode === $defaultCode,
                'sortOrder' => $index,
            ];
        }

        if ($definitions === []) {
            return [
                [
                    'code' => $defaultCode,
                    'label' => $defaultCode,
                    'status' => self::STATUS_ACTIVE,
                    'isDefault' => true,
                    'sortOrder' => 0,
                ],
            ];
        }

        if (! collect($definitions)->contains('isDefault', true)) {
            $definitions[0]['isDefault'] = true;
            $definitions[0]['status'] = self::STATUS_ACTIVE;
        }

        return $this->normalizeDefinitions($definitions);
    }

    public function bootstrapApplicationState(?array $definitions = null): void
    {
        $this->bootstrapApplicationLocales($definitions);
    }

    public function bootstrapApplicationLocales(?array $definitions = null): void
    {
        $definitions ??= $this->all();

        $default = collect($definitions)->firstWhere('isDefault', true) ?? ($definitions[0] ?? null);

        if (! is_array($default)) {
            return;
        }

        $editableCodes = array_values(array_map(
            static fn (array $locale): string => $locale['code'],
            array_filter(
                $definitions,
                static fn (array $locale): bool => in_array($locale['status'], [self::STATUS_ACTIVE, self::STATUS_DRAFT], true),
            ),
        ));

        if ($editableCodes === []) {
            $editableCodes = [$default['code']];
        }

        $currentLocale = $this->normalizeCode((string) config('app.locale', App::currentLocale()));

        if ($currentLocale === '' || ! in_array($currentLocale, $editableCodes, true)) {
            $currentLocale = $default['code'];
        }

        config([
            'app.locale' => $currentLocale,
            'app.fallback_locale' => $default['code'],
            'translatable.locales' => $editableCodes,
        ]);

        App::setLocale($currentLocale);

        $localesClass = 'Astrotomic\\Translatable\\Locales';

        if (class_exists($localesClass)) {
            app($localesClass)->load();
        }
    }

    public function flush(): void
    {
        Cache::store($this->cacheStore())->forget($this->cacheKey());
    }

    /**
     * @param  iterable<LocaleSetting>  $rows
     * @return array<int, array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}>
     */
    protected function toDefinitions(iterable $rows): array
    {
        return collect($rows)
            ->map(fn (LocaleSetting $locale): array => $this->toDefinition($locale))
            ->values()
            ->all();
    }

    /**
     * @return array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}
     */
    protected function toDefinition(LocaleSetting $locale): array
    {
        return [
            'code' => $this->normalizeCode($locale->code),
            'label' => (string) $locale->label,
            'status' => $this->normalizeStatus($locale->status),
            'isDefault' => (bool) $locale->is_default,
            'sortOrder' => (int) $locale->sort_order,
        ];
    }

    /**
     * @param  array<int, mixed>  $definitions
     * @return array<int, array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}>
     */
    protected function normalizeDefinitions(array $definitions): array
    {
        $items = [];

        foreach ($definitions as $index => $definition) {
            if (! is_array($definition) && ! is_object($definition)) {
                continue;
            }

            $code = $this->normalizeCode((string) data_get($definition, 'code', ''));

            if ($code === '') {
                continue;
            }

            $items[$code] = [
                'code' => $code,
                'label' => (string) data_get($definition, 'label', $code),
                'status' => $this->normalizeStatus((string) data_get($definition, 'status', self::STATUS_ACTIVE)),
                'isDefault' => (bool) data_get($definition, 'isDefault', data_get($definition, 'is_default', false)),
                'sortOrder' => (int) data_get($definition, 'sortOrder', data_get($definition, 'sort_order', $index)),
            ];
        }

        if ($items === []) {
            return [];
        }

        $defaultItem = collect($items)->firstWhere('isDefault', true);
        $defaultCode = is_array($defaultItem)
            ? (string) ($defaultItem['code'] ?? array_key_first($items))
            : (string) array_key_first($items);

        foreach ($items as $code => &$definition) {
            $definition['isDefault'] = $code === $defaultCode;
            $definition['status'] = $definition['isDefault']
                ? self::STATUS_ACTIVE
                : $definition['status'];
        }
        unset($definition);

        usort($items, static function (array $left, array $right): int {
            if ($left['isDefault'] !== $right['isDefault']) {
                return $right['isDefault'] <=> $left['isDefault'];
            }

            if ($left['sortOrder'] !== $right['sortOrder']) {
                return $left['sortOrder'] <=> $right['sortOrder'];
            }

            return $left['code'] <=> $right['code'];
        });

        return array_values($items);
    }

    protected function cacheStore(): ?string
    {
        $store = config('settings.cache_store');

        return is_string($store) && trim($store) !== ''
            ? $store
            : null;
    }

    protected function cacheKey(): string
    {
        return (string) config('settings.cache_key', 'settings.locales');
    }

    protected function normalizeCode(string $code): string
    {
        return Str::of($code)->trim()->lower()->value();
    }

    protected function normalizeStatus(string|LocaleStatus $status): string
    {
        if ($status instanceof LocaleStatus) {
            $status = $status->value;
        }

        return in_array($status, [self::STATUS_ACTIVE, self::STATUS_DRAFT, self::STATUS_INACTIVE], true)
            ? $status
            : self::STATUS_ACTIVE;
    }

    /**
     * @return array<int, string>
     */
    protected function configuredLocales(): array
    {
        $raw = env('TRANSLATABLE_LOCALES');

        if (is_string($raw) && trim($raw) !== '') {
            return ConfiguredLocaleCodes::from($raw, (string) config('translatable.locale_separator', '-'));
        }

        return ConfiguredLocaleCodes::from(
            config('translatable.locales', []),
            (string) config('translatable.locale_separator', '-'),
        );
    }
}
