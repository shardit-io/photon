<?php

namespace Init\Commerce\Catalog\Enums;

enum CatalogPricingSource: string
{
    case BASE = 'base';
    case RULE = 'rule';
    case MANUAL = 'manual';

    public static function options(): array
    {
        return [
            self::BASE->value => 'Базовая цена',
            self::RULE->value => 'Правило наценки',
            self::MANUAL->value => 'Ручная цена',
        ];
    }
}
