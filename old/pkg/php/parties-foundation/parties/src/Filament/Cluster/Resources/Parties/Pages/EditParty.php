<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Init\Parties\Filament\Cluster\Resources\Parties\PartyResource;

class EditParty extends EditRecord
{
    protected static string $resource = PartyResource::class;
    protected static null|string $title = "Редактирование Участника";

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
