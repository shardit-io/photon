<?php

namespace Init\Parties\Listing\Filament\Resources\Listings\Components;

use Filament\Infolists\Components\TextEntry;
use Init\Parties\Listing\Filament\Resources\Listings\PartyListingResource;
use Init\Parties\Models\Party;

class PartyListingPlateEntry
{
    public static function make(): TextEntry
    {
        return TextEntry::make('party_listing_plate')
            ->hiddenLabel()
            ->columnSpan(1)
            ->state(function (?Party $record) {
                $listing = $record ? $record->listing()->with('terms')->first() : null;

                return view('parties-listing::filament.parties.listing-plate', [
                    'party' => $record,
                    'listing' => $listing,
                    'url' => $record ? PartyListingResource::getUrl('party', ['party' => $record]) : null,
                ]);
            });
    }
}
