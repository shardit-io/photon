<?php

namespace Init\Parties\Listing\Filament\Resources\Listings\Components;

use Filament\Infolists\Components\TextEntry;
use Init\Parties\Listing\Filament\Resources\Listings\PartyListingResource;
use Init\Parties\Models\PartyAddress;

class PartyAddressListingPlateEntry
{
    public static function make(): TextEntry
    {
        return TextEntry::make('party_address_listing_plate')
            ->hiddenLabel()
            ->columnSpanFull()
            ->state(function (?PartyAddress $record) {
                $listing = $record ? $record->listing()->with('terms')->first() : null;

                return view('parties-listing::filament.parties.listing-plate', [
                    'party' => $record?->party,
                    'listing' => $listing,
                    'url' => ($record && $record->party_id)
                        ? PartyListingResource::getUrl('address', ['party' => $record->party_id, 'address' => $record])
                        : null,
                ]);
            });
    }
}
