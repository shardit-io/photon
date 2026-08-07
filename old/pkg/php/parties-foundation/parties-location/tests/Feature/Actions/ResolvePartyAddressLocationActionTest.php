<?php

use Init\Parties\Location\Actions\ResolvePartyAddressLocationAction;

it('resolves ResolvePartyAddressLocationAction from the container', function () {
    expect(app(ResolvePartyAddressLocationAction::class))->toBeInstanceOf(ResolvePartyAddressLocationAction::class);
});

it('covers ResolvePartyAddressLocationAction behavior')->todo();
