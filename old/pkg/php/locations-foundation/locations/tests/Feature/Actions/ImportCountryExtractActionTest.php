<?php

use Init\Locations\Actions\ImportCountryExtractAction;

it('resolves ImportCountryExtractAction from the container', function () {
    expect(app(ImportCountryExtractAction::class))->toBeInstanceOf(ImportCountryExtractAction::class);
});

it('covers ImportCountryExtractAction behavior')->todo();
