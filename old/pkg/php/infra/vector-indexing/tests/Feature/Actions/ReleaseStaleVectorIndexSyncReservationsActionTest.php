<?php

use Init\VectorIndexing\Actions\ReleaseStaleVectorIndexSyncReservationsAction;

it('resolves ReleaseStaleVectorIndexSyncReservationsAction from the container', function () {
    expect(app(ReleaseStaleVectorIndexSyncReservationsAction::class))->toBeInstanceOf(ReleaseStaleVectorIndexSyncReservationsAction::class);
});

it('covers ReleaseStaleVectorIndexSyncReservationsAction behavior')->todo();
