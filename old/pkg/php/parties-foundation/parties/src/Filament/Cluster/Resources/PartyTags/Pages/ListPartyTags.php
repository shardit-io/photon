<?php

namespace Init\Parties\Filament\Cluster\Resources\PartyTags\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Parties\Filament\Cluster\Resources\PartyTags\PartyTagResource;

class ListPartyTags extends ListRecords
{
    protected static string $resource = PartyTagResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}