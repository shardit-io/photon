<?php

namespace Init\Commerce\Catalog\Enums;

enum CatalogItemStatus: string
{
    case DRAFT = 'draft';
    case ACTIVE = 'active';
    case ARCHIVED = 'archived';

    public static function options(): array
    {
        return [
            self::DRAFT->value => 'Черновик',
            self::ACTIVE->value => 'Активен',
            self::ARCHIVED->value => 'Архив',
        ];
    }
}
