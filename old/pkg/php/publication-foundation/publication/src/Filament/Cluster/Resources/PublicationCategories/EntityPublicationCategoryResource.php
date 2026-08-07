<?php

namespace Init\Publication\Filament\Cluster\Resources\PublicationCategories;

abstract class EntityPublicationCategoryResource extends PublicationCategoryResource
{
    protected static ?string $entityCode = null;

    public static function getScopedEntityCode(): ?string
    {
        return static::$entityCode;
    }
}
