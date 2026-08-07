<?php

namespace Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\TaxonomyTermResource;

class ListTaxonomyTerms extends ListRecords
{
    protected static string $resource = TaxonomyTermResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
