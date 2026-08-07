<?php

namespace Init\Parties\Membership\Filament\Resources\Memberships\Components;

use Filament\Infolists\Components\TextEntry;
use Init\Parties\Membership\Filament\Resources\Memberships\PartyUserMembershipResource;
use Init\Parties\Models\Party;

class PartyMembershipPlateEntry
{
    public static function make(): TextEntry
    {
        return TextEntry::make('party_membership_plate')
            ->hiddenLabel()
            ->columnSpan(1)
            ->state(function (?Party $record) {
                $memberships = $record ? $record->userMemberships()->with('user')->get() : collect();

                return view('parties-membership::filament.parties.membership-plate', [
                    'party' => $record,
                    'memberships' => $memberships,
                    'url' => $record ? PartyUserMembershipResource::getUrl('party', ['party' => $record]) : null,
                ]);
            });
    }
}
