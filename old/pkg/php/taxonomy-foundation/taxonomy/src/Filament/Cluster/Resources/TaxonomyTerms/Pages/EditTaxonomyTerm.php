<?php

namespace Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\Schemas\TaxonomyTermForm;
use Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\TaxonomyTermResource;

class EditTaxonomyTerm extends EditRecord
{
    protected static string $resource = TaxonomyTermResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [
            ...$data,
            ...TaxonomyTermForm::translationState($this->record),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
