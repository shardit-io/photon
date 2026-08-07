<?php

namespace Init\Publication\Filament\Cluster\Resources\PublicationTags\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Publication\Filament\Cluster\Resources\PublicationTags\PublicationTagResource;

class ListPublicationTags extends ListRecords
{
    protected static string $resource = PublicationTagResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
