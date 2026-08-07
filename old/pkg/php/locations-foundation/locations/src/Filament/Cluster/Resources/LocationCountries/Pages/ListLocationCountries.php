<?php

namespace Init\Locations\Filament\Cluster\Resources\LocationCountries\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Locations\Filament\Cluster\Resources\LocationCountries\LocationCountryResource;

class ListLocationCountries extends ListRecords
{
    protected static string $resource = LocationCountryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
