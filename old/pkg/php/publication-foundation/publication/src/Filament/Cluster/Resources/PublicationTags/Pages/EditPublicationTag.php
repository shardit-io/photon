<?php

namespace Init\Publication\Filament\Cluster\Resources\PublicationTags\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Init\Publication\Filament\Cluster\Resources\PublicationTags\PublicationTagResource;
use Init\Publication\Support\PublicationEntityRegistry;

class EditPublicationTag extends EditRecord
{
    protected static string $resource = PublicationTagResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['entity_code'] = PublicationEntityRegistry::findEntityCodeByTaxonomy($this->record->taxonomy?->code);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $entityCode = (string) ($data['entity_code'] ?? PublicationEntityRegistry::findEntityCodeByTaxonomy($this->record->taxonomy?->code));
        $data['taxonomy_id'] = PublicationEntityRegistry::tagTaxonomyId($entityCode) ?? $this->record->taxonomy_id;
        unset($data['entity_code']);

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
