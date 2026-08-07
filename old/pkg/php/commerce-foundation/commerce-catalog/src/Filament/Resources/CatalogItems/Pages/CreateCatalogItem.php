<?php

namespace Init\Commerce\Catalog\Filament\Resources\CatalogItems\Pages;

use Filament\Resources\Pages\CreateRecord;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\CatalogItemResource;

class CreateCatalogItem extends CreateRecord
{
    use DispatchesEventSourcedMutations;

    protected static string $resource = CatalogItemResource::class;
}
