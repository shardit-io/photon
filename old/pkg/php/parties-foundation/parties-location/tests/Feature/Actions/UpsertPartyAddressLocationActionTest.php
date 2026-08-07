<?php

use Init\Parties\Location\Actions\UpsertPartyAddressLocationAction;

it('resolves UpsertPartyAddressLocationAction from the container', function () {
    expect(app(UpsertPartyAddressLocationAction::class))->toBeInstanceOf(UpsertPartyAddressLocationAction::class);
});

it('covers UpsertPartyAddressLocationAction behavior')->todo();
