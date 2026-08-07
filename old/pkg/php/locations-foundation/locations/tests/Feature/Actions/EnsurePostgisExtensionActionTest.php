<?php

use Init\Locations\Actions\EnsurePostgisExtensionAction;

it('resolves EnsurePostgisExtensionAction from the container', function () {
    expect(app(EnsurePostgisExtensionAction::class))->toBeInstanceOf(EnsurePostgisExtensionAction::class);
});

it('covers EnsurePostgisExtensionAction behavior')->todo();
