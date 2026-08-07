<?php

use Init\Parties\Actions\CreateParty;

it('resolves CreateParty from the container', function () {
    expect(app(CreateParty::class))->toBeInstanceOf(CreateParty::class);
});

it('covers CreateParty behavior')->todo();
