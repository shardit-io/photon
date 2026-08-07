<?php

namespace Init\Publication\Filament\Cluster\Resources\PublicationTags\Pages;

use Filament\Resources\Pages\CreateRecord;
use Init\Publication\Filament\Cluster\Resources\PublicationTags\PublicationTagResource;
use Init\Publication\Support\PublicationEntityRegistry;

class CreatePublicationTag extends CreateRecord
{
    protected static string $resource = PublicationTagResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['taxonomy_id'] = PublicationEntityRegistry::tagTaxonomyId((string) $data['entity_code']);
        unset($data['entity_code']);

        return $data;
    }
}
