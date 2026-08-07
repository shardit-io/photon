<?php

use Init\VectorIndexing\Actions\SyncVectorIndexChunkAction;

it('resolves SyncVectorIndexChunkAction from the container', function () {
    expect(app(SyncVectorIndexChunkAction::class))->toBeInstanceOf(SyncVectorIndexChunkAction::class);
});

it('covers SyncVectorIndexChunkAction behavior')->todo();
