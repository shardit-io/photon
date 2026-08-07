<?php

namespace Init\Parties\Location\Actions;

use Init\Locations\Models\Location;
use Init\Parties\Location\Models\PartyAddressLocation;

class UpsertPartyAddressLocationAction
{
    public function execute(string $addressId, Location $location): PartyAddressLocation
    {
        return tap(
            PartyAddressLocation::query()->updateOrCreate(
                ['party_address_id' => $addressId],
                ['loc_id' => $location->getKey()],
            ),
            static function (PartyAddressLocation $binding): void {
                $binding->refresh();
            },
        );
    }
}
