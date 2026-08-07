<?php

namespace Init\Parties\Listing\Filament\Resources\Listings\Pages;

use Filament\Resources\Pages\ListRecords;
use Init\Parties\Listing\Filament\Resources\Listings\PartyListingResource;

class ListListings extends ListRecords
{
    protected static string $resource = PartyListingResource::class;
}
