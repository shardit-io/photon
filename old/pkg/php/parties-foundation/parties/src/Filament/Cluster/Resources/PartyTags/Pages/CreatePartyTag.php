<?php

namespace Init\Parties\Filament\Cluster\Resources\PartyTags\Pages;

use Filament\Resources\Pages\CreateRecord;
use Init\Parties\Filament\Cluster\Resources\PartyTags\PartyTagResource;

class CreatePartyTag extends CreateRecord
{
    protected static string $resource = PartyTagResource::class;
}