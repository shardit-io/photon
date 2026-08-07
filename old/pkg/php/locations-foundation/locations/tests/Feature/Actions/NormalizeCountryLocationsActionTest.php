<?php

use Init\Locations\Actions\NormalizeCountryLocationsAction;

it('resolves NormalizeCountryLocationsAction from the container', function () {
    expect(app(NormalizeCountryLocationsAction::class))->toBeInstanceOf(NormalizeCountryLocationsAction::class);
});

it('covers NormalizeCountryLocationsAction behavior')->todo();
