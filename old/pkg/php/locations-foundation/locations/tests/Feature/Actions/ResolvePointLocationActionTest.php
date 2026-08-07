<?php

use Init\Locations\Actions\ResolvePointLocationAction;

it('resolves ResolvePointLocationAction from the container', function () {
    expect(app(ResolvePointLocationAction::class))->toBeInstanceOf(ResolvePointLocationAction::class);
});

it('covers ResolvePointLocationAction behavior')->todo();
