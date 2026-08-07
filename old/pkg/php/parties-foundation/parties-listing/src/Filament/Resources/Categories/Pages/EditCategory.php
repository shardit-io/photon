<?php

namespace Init\Parties\Listing\Filament\Resources\Categories\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Init\Parties\Listing\Filament\Resources\Categories\CategoryResource;
use Init\Parties\Listing\Filament\Resources\Categories\Schemas\CategoryForm;

class EditCategory extends EditRecord
{
    protected static string $resource = CategoryResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [
            ...$data,
            ...CategoryForm::translationState($this->record),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
