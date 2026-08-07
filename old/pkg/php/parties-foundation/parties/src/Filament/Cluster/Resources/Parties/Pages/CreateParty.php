<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Pages;

use Filament\Resources\Pages\CreateRecord;
use Init\Parties\Filament\Cluster\Resources\Parties\PartyResource;

class CreateParty extends CreateRecord
{
    protected static string $resource = PartyResource::class;

    protected static null|string $title = "Создание Участника";
}
