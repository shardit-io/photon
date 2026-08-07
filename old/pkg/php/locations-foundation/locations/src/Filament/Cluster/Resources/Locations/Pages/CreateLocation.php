<?php

namespace Init\Locations\Filament\Cluster\Resources\Locations\Pages;

use Filament\Resources\Pages\CreateRecord;
use Init\Locations\Filament\Cluster\Resources\Locations\LocationResource;

class CreateLocation extends CreateRecord
{
    protected static string $resource = LocationResource::class;
}
