<?php

use Init\Settings\Support\ConfiguredLocaleCodes;

$appLocale = strtolower((string) env('APP_LOCALE', 'en'));
$fallbackLocale = strtolower((string) env('APP_FALLBACK_LOCALE', $appLocale));
$defaultLocales = implode(',', array_values(array_unique([$appLocale, $fallbackLocale])));
$configuredLocales = ConfiguredLocaleCodes::from(
    env('TRANSLATABLE_LOCALES', $defaultLocales),
    '-',
);

return [
    'locales' => $configuredLocales === [] ? [$fallbackLocale] : $configuredLocales,
    'locale_separator' => '-',
    'fallback_locale' => $fallbackLocale,
];
