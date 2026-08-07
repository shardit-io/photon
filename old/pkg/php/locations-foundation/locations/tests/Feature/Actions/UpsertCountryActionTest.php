<?php

use Init\Locations\Actions\UpsertCountryAction;

it('resolves UpsertCountryAction from the container', function () {
    expect(app(UpsertCountryAction::class))->toBeInstanceOf(UpsertCountryAction::class);
});

it('covers UpsertCountryAction behavior')->todo();
