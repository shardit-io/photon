<?php

use Init\LocationsVectorIndexing\Actions\SearchLocationsAction;

it('resolves SearchLocationsAction from the container', function () {
    expect(app(SearchLocationsAction::class))->toBeInstanceOf(SearchLocationsAction::class);
});

it('covers SearchLocationsAction behavior')->todo();
