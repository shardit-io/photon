<?php

namespace Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\TaxonomyResource;

class ListTaxonomies extends ListRecords
{
    protected static string $resource = TaxonomyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}