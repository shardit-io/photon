<?php

namespace Init\Publication\Filament\Cluster\Resources\PublicationCategories\Pages;

use Filament\Resources\Pages\CreateRecord;
use Init\Publication\Filament\Cluster\Resources\PublicationCategories\PublicationCategoryResource;
use Init\Publication\Support\PublicationEntityRegistry;

class CreatePublicationCategory extends CreateRecord
{
    protected static string $resource = PublicationCategoryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['taxonomy_id'] = PublicationEntityRegistry::categoryTaxonomyId((string) $data['entity_code']);
        unset($data['entity_code']);

        return $data;
    }
}
