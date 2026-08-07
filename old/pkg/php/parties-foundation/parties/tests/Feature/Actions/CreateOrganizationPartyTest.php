<?php

use Init\Parties\Actions\CreateOrganizationParty;

it('resolves CreateOrganizationParty from the container', function () {
    expect(app(CreateOrganizationParty::class))->toBeInstanceOf(CreateOrganizationParty::class);
});

it('covers CreateOrganizationParty behavior')->todo();
