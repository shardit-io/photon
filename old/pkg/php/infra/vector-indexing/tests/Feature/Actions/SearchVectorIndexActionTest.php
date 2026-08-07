<?php

use Init\VectorIndexing\Actions\SearchVectorIndexAction;

it('resolves SearchVectorIndexAction from the container', function () {
    expect(app(SearchVectorIndexAction::class))->toBeInstanceOf(SearchVectorIndexAction::class);
});

it('covers SearchVectorIndexAction behavior')->todo();
