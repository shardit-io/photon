<?php

namespace Init\Publication\Filament\Cluster\Resources\Publications;

abstract class EntityPublicationResource extends PublicationResource
{
    protected static ?string $entityCode = null;

    public static function getScopedEntityCode(): ?string
    {
        return static::$entityCode;
    }
}
