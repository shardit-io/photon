<?php

namespace Init\Locations\Filament\Cluster\Resources\LocationCountries\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Init\Locations\Filament\Cluster\Resources\LocationCountries\LocationCountryResource;

class EditLocationCountry extends EditRecord
{
    protected static string $resource = LocationCountryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
