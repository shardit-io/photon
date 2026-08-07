<?php

use Init\VectorIndexing\Actions\ClaimVectorIndexSyncRowsAction;

it('resolves ClaimVectorIndexSyncRowsAction from the container', function () {
    expect(app(ClaimVectorIndexSyncRowsAction::class))->toBeInstanceOf(ClaimVectorIndexSyncRowsAction::class);
});

it('covers ClaimVectorIndexSyncRowsAction behavior')->todo();
