<?php

namespace Init\Commerce\Catalog\Filament\Resources\CatalogPriceRules\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Init\Commerce\Catalog\Filament\Resources\CatalogPriceRules\CatalogPriceRuleResource;

class EditCatalogPriceRule extends EditRecord
{
    protected static string $resource = CatalogPriceRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
