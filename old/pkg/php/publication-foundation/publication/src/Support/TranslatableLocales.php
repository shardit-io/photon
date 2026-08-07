<?php

namespace Init\Publication\Support;

use Init\Settings\Support\TranslatableLocales as SettingsTranslatableLocales;

final class TranslatableLocales
{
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
        return SettingsTranslatableLocales::editable();
    }

    /**
     * @return array<int, string>
     */
    public static function publicLocales(): array
    {
        return SettingsTranslatableLocales::publicLocales();
    }

    public static function primary(): string
    {
        return SettingsTranslatableLocales::primary();
    }

    /**
     * @return array<string, string>
     */
    public static function editableOptions(): array
    {
        return SettingsTranslatableLocales::editableOptions();
    }
}
