<?php

namespace Init\Commerce\Catalog\Filament\Resources\CatalogItems\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\CatalogItemResource;

class ListCatalogItems extends ListRecords
{
    protected static string $resource = CatalogItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
