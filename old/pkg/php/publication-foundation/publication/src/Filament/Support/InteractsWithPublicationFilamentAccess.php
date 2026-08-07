<?php

declare(strict_types=1);

namespace Init\Publication\Filament\Support;

trait InteractsWithPublicationFilamentAccess
{
    protected static function publicationFilamentAccess(): PublicationFilamentAccess
    {
        /** @var PublicationFilamentAccess $access */
        $access = app(PublicationFilamentAccess::class);

        return $access;
    }
}
