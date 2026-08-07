<?php

use Init\Locations\Actions\InspectCountryExtractAction;

it('resolves InspectCountryExtractAction from the container', function () {
    expect(app(InspectCountryExtractAction::class))->toBeInstanceOf(InspectCountryExtractAction::class);
});

it('covers InspectCountryExtractAction behavior')->todo();
