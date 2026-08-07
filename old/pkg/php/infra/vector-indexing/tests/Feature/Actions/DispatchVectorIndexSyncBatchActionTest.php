<?php

use Init\VectorIndexing\Actions\DispatchVectorIndexSyncBatchAction;

it('resolves DispatchVectorIndexSyncBatchAction from the container', function () {
    expect(app(DispatchVectorIndexSyncBatchAction::class))->toBeInstanceOf(DispatchVectorIndexSyncBatchAction::class);
});

it('covers DispatchVectorIndexSyncBatchAction behavior')->todo();
