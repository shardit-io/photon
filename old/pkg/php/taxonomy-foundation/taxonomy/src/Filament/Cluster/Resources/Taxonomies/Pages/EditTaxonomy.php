<?php

namespace Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\Schemas\TaxonomyForm;
use Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\TaxonomyResource;

class EditTaxonomy extends EditRecord
{
    protected static string $resource = TaxonomyResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [
            ...$data,
            ...TaxonomyForm::translationState($this->record),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
