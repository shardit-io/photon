<?php

namespace Init\Commerce\Catalog\Filament\Resources\CatalogPriceRules\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Commerce\Catalog\Filament\Resources\CatalogPriceRules\CatalogPriceRuleResource;

class ListCatalogPriceRules extends ListRecords
{
    protected static string $resource = CatalogPriceRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
