<?php

use Init\Locations\Actions\ResolveContainingLocationAction;

it('resolves ResolveContainingLocationAction from the container', function () {
    expect(app(ResolveContainingLocationAction::class))->toBeInstanceOf(ResolveContainingLocationAction::class);
});

it('covers ResolveContainingLocationAction behavior')->todo();
