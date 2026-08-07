<?php

use Init\Locations\Actions\FindNearestLocationAction;

it('resolves FindNearestLocationAction from the container', function () {
    expect(app(FindNearestLocationAction::class))->toBeInstanceOf(FindNearestLocationAction::class);
});

it('covers FindNearestLocationAction behavior')->todo();
