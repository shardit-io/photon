<?php

namespace Init\Commerce\Catalog\Enums;

enum CatalogOptionGroupSelectionMode: string
{
    case SINGLE = 'single';
    case MULTIPLE = 'multiple';

    public static function options(): array
    {
        return [
            self::SINGLE->value => 'Один вариант',
            self::MULTIPLE->value => 'Несколько вариантов',
        ];
    }
}
