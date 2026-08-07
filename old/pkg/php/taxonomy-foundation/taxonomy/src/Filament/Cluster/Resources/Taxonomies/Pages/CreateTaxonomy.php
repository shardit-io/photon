<?php

namespace Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\Pages;

use Filament\Resources\Pages\CreateRecord;
use Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\TaxonomyResource;

class CreateTaxonomy extends CreateRecord
{
    protected static string $resource = TaxonomyResource::class;
}