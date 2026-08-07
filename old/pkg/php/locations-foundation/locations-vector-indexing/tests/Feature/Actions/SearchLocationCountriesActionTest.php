<?php

use Init\LocationsVectorIndexing\Actions\SearchLocationCountriesAction;

it('resolves SearchLocationCountriesAction from the container', function () {
    expect(app(SearchLocationCountriesAction::class))->toBeInstanceOf(SearchLocationCountriesAction::class);
});

it('covers SearchLocationCountriesAction behavior')->todo();
