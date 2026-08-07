<?php

namespace Init\Seo\Support;

final class NumberParser
{
    public static function parse(string|int|float|null $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $normalized = str_replace([' ', ','], ['', '.'], (string) $value);

        return is_numeric($normalized) ? (float) $normalized : null;
    }
}
