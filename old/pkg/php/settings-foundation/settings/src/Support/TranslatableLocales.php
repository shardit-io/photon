<?php

namespace Init\Settings\Support;

use Illuminate\Support\Collection;

final class TranslatableLocales
{
    /**
     * @return Collection<int, array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}>
     */
    public static function definitions(): Collection
    {
        return collect(app(LocaleRegistry::class)->all());
    }

    /**
     * @return Collection<int, array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}>
     */
    public static function editableDefinitions(): Collection
    {
        return collect(app(LocaleRegistry::class)->editable());
    }

    /**
     * @return Collection<int, array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}>
     */
    public static function publicDefinitions(): Collection
    {
        return collect(app(LocaleRegistry::class)->publicLocales());
    }

    /**
     * @return array<int, string>
     */
    public static function all(): array
    {
        return static::editable();
    }

    /**
     * @return array<int, string>
     */
    public static function editable(): array
    {
        return app(LocaleRegistry::class)->editableCodes();
    }

    /**
     * @return array<int, string>
     */
    public static function publicLocales(): array
    {
        return app(LocaleRegistry::class)->publicCodes();
    }

    public static function primary(): string
    {
        return (string) data_get(app(LocaleRegistry::class)->default(), 'code', config('app.locale', 'en'));
    }

    /**
     * @return array<string, string>
     */
    public static function editableOptions(): array
    {
        return app(LocaleRegistry::class)->editableOptions();
    }

    /**
     * @return array<string, string>
     */
    public static function publicOptions(): array
    {
        return app(LocaleRegistry::class)->publicOptions();
    }
}
