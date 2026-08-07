<?php

namespace Init\Parties\Membership\Http;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Init\Parties\Membership\Models\PartyUserMembership;

class PartyUserMembershipsController
{
    public function index(): LengthAwarePaginator
    {
        return PartyUserMembership::query()
            ->with([
                'party.organizationProfile',
                'party.personProfile',
                'user',
            ])
            ->paginate();
    }
}
