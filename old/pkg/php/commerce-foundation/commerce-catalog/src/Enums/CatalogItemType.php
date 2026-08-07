<?php

namespace Init\Commerce\Catalog\Enums;

enum CatalogItemType: string
{
    case PRODUCT = 'product';
    case SERVICE = 'service';

    public static function options(): array
    {
        return [
            self::PRODUCT->value => 'Товар',
            self::SERVICE->value => 'Услуга',
        ];
    }
}
