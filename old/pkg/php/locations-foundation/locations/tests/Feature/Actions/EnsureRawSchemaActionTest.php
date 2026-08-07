<?php

use Init\Locations\Actions\EnsureRawSchemaAction;

it('resolves EnsureRawSchemaAction from the container', function () {
    expect(app(EnsureRawSchemaAction::class))->toBeInstanceOf(EnsureRawSchemaAction::class);
});

it('covers EnsureRawSchemaAction behavior')->todo();
