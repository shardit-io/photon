<?php

namespace Init\Publication\Filament\Cluster\Resources\PublicationCategories\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Publication\Filament\Cluster\Resources\PublicationCategories\PublicationCategoryResource;

class ListPublicationCategories extends ListRecords
{
    protected static string $resource = PublicationCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
