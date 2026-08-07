<?php

namespace Init\Parties\Listing\Filament\Resources\Listings\Components;

use Filament\Infolists\Components\TextEntry;
use Init\Parties\Listing\Filament\Resources\Listings\PartyListingResource;
use Init\Parties\Models\PartyContact;

class PartyContactListingPlateEntry
{
    public static function make(): TextEntry
    {
        return TextEntry::make('party_contact_listing_plate')
            ->hiddenLabel()
            ->columnSpanFull()
            ->state(function (?PartyContact $record) {
                $listing = $record ? $record->listing()->with('terms')->first() : null;

                return view('parties-listing::filament.parties.listing-plate', [
                    'party' => $record?->party,
                    'listing' => $listing,
                    'url' => ($record && $record->party_id)
                        ? PartyListingResource::getUrl('contact', ['party' => $record->party_id, 'contact' => $record])
                        : null,
                ]);
            });
    }
}
