<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Schemas;

use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class PartyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Tabs::make()
                    ->persistTabInQueryString()
                    ->schema([
                        Tab::make('Основная информация')->schema([
                            PartyBaseForm::make(),
                        ]),

                        Tab::make('Контакты')->schema([
                            PartyContactsSection::make(),
                        ]),

                        Tab::make('Адреса')->schema([
                            PartyAddressesSection::make(),
                        ]),

                        Tab::make('Дополнительно')->schema([
                            PartyCapabilitiesSection::make(),
                            PartyIdentifiersSection::make(),
                            PartyRelationshipsSection::make(),
                            PartyTagsSection::make(),
                            PartyMetaSection::make(),
                        ]),
                    ]),
            ]);
    }
}
