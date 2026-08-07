<?php

namespace Init\Locations\Filament\Cluster\Resources\LocationCountries\Pages;

use Filament\Resources\Pages\CreateRecord;
use Init\Locations\Filament\Cluster\Resources\LocationCountries\LocationCountryResource;

class CreateLocationCountry extends CreateRecord
{
    protected static string $resource = LocationCountryResource::class;
}
