<?php

namespace Init\Parties\Filament\Cluster\Resources\PartyTags\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Init\Parties\Filament\Cluster\Resources\PartyTags\PartyTagResource;

class EditPartyTag extends EditRecord
{
    protected static string $resource = PartyTagResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}