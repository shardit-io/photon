<?php

namespace Init\Parties\Filament\Cluster\Resources\PartyTags\Schemas;

use Filament\Schemas\Schema;

class PartyTagForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                PartyTagMainSection::make(),
                PartyTagMetaSection::make(),
            ]);
    }
}
