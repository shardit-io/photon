<?php

namespace Init\Publication\Filament\Cluster\Resources\PublicationTags;

abstract class EntityPublicationTagResource extends PublicationTagResource
{
    protected static ?string $entityCode = null;

    public static function getScopedEntityCode(): ?string
    {
        return static::$entityCode;
    }
}
