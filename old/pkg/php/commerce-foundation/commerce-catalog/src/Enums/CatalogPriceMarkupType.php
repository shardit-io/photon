<?php

namespace Init\Commerce\Catalog\Enums;

enum CatalogPriceMarkupType: string
{
    case PERCENTAGE = 'percentage';
    case FIXED = 'fixed';

    public static function options(): array
    {
        return [
            self::PERCENTAGE->value => 'Процент',
            self::FIXED->value => 'Фиксированная сумма',
        ];
    }
}
