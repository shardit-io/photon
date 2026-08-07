<?php

declare(strict_types=1);

namespace Init\Settings\Support;

use Illuminate\Support\Str;

final class ConfiguredLocaleCodes
{
    /**
     * @return array<int, string>
     */
    public static function from(mixed $configured, string $separator = '-'): array
    {
        $separator = trim($separator) !== '' ? $separator : '-';

        if (is_string($configured)) {
            return array_values(array_filter(array_map(
                static fn (string $item): string => self::normalizeCode($item),
                preg_split('/\s*,\s*/', $configured) ?: [],
            )));
        }

        if (! is_array($configured)) {
            return [];
        }

        $codes = [];

        foreach ($configured as $key => $locale) {
            if (is_string($key) && is_array($locale)) {
                $language = self::normalizeCode($key);

                if ($language === '') {
                    continue;
                }

                $codes[$language] = $language;

                foreach ($locale as $country) {
                    if (! is_string($country)) {
                        continue;
                    }

                    $countryCode = self::normalizeCode($country);

                    if ($countryCode === '') {
                        continue;
                    }

                    $compoundCode = self::normalizeCode($language.$separator.$countryCode);
                    $codes[$compoundCode] = $compoundCode;
                }

                continue;
            }

            if (! is_string($locale)) {
                continue;
            }

            $code = self::normalizeCode($locale);

            if ($code === '') {
                continue;
            }

            $codes[$code] = $code;
        }

        return array_values($codes);
    }

    private static function normalizeCode(string $code): string
    {
        return Str::of($code)
            ->trim()
            ->lower()
            ->replace('_', '-')
            ->value();
    }
}
