<?php

namespace Init\Parties\Location\Filament\Resources\PartyAddressLocations\Components;

use Filament\Infolists\Components\TextEntry;
use Init\Parties\Location\Filament\Resources\PartyAddressLocations\PartyAddressLocationResource;
use Init\Parties\Location\Support\PartyAddressLocationPresenter;
use Init\Parties\Models\PartyAddress;

class PartyAddressLocationPlateEntry
{
    public static function make(): TextEntry
    {
        return TextEntry::make('party_address_location_plate')
            ->hiddenLabel()
            ->columnSpanFull()
            ->state(function (?PartyAddress $record) {
                $binding = $record ? $record->locationBinding()->with('location.country')->first() : null;
                $location = $binding?->location;

                return view('parties-location::filament.parties.location-plate', [
                    'address' => $record,
                    'location' => $location,
                    'metaLabel' => PartyAddressLocationPresenter::locationMetaLabel($location),
                    'url' => ($record && $record->party_id)
                        ? PartyAddressLocationResource::getUrl('address', ['party' => $record->party_id, 'address' => $record])
                        : null,
                ]);
            });
    }
}
