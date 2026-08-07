<?php

namespace Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\Pages;

use Filament\Resources\Pages\CreateRecord;
use Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\TaxonomyTermResource;

class CreateTaxonomyTerm extends CreateRecord
{
    protected static string $resource = TaxonomyTermResource::class;
}