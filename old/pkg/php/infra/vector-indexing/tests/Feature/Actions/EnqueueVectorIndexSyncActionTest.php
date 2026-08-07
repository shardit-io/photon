<?php

use Init\VectorIndexing\Actions\EnqueueVectorIndexSyncAction;

it('resolves EnqueueVectorIndexSyncAction from the container', function () {
    expect(app(EnqueueVectorIndexSyncAction::class))->toBeInstanceOf(EnqueueVectorIndexSyncAction::class);
});

it('covers EnqueueVectorIndexSyncAction behavior')->todo();
