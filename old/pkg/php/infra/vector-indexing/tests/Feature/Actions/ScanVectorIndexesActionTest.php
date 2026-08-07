<?php

use Init\VectorIndexing\Actions\ScanVectorIndexesAction;

it('resolves ScanVectorIndexesAction from the container', function () {
    expect(app(ScanVectorIndexesAction::class))->toBeInstanceOf(ScanVectorIndexesAction::class);
});

it('covers ScanVectorIndexesAction behavior')->todo();
