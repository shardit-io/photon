<?php

namespace Init\Commerce\Catalog\Enums;

enum CatalogInventoryMode: string
{
    case TRACKED = 'tracked';
    case UNTRACKED = 'untracked';

    public static function options(): array
    {
        return [
            self::TRACKED->value => 'Учитывать склад',
            self::UNTRACKED->value => 'Без складского учёта',
        ];
    }
}
