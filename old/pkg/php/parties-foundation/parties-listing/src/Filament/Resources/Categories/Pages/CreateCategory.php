<?php

namespace Init\Parties\Listing\Filament\Resources\Categories\Pages;

use Filament\Resources\Pages\CreateRecord;
use Init\Parties\Listing\Filament\Resources\Categories\CategoryResource;
use Init\Parties\Listing\Enums\PartyListingTaxonomy;
use Init\Taxonomy\Models\Taxonomy;

class CreateCategory extends CreateRecord
{
    protected static string $resource = CategoryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $taxonomyId = $data['taxonomy_id'] ?? Taxonomy::where('code', PartyListingTaxonomy::CATEGORIES->value)->first()?->id;
        unset($data['taxonomy_id']);

        return array_merge(
            ['taxonomy_id' => $taxonomyId],
            $data
        );
    }
}
