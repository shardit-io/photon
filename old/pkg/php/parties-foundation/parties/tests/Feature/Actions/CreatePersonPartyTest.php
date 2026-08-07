<?php

use Init\Parties\Actions\CreatePersonParty;

it('resolves CreatePersonParty from the container', function () {
    expect(app(CreatePersonParty::class))->toBeInstanceOf(CreatePersonParty::class);
});

it('covers CreatePersonParty behavior')->todo();
