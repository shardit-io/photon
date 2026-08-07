<?php

namespace Init\Parties\Membership\Filament\Resources\Memberships\Pages;

use Filament\Resources\Pages\ListRecords;
use Init\Parties\Membership\Filament\Resources\Memberships\PartyUserMembershipResource;

class ListPartyUserMemberships extends ListRecords
{
    protected static string $resource = PartyUserMembershipResource::class;
}
