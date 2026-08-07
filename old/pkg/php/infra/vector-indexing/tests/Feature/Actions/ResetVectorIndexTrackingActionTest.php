<?php

use Init\VectorIndexing\Actions\ResetVectorIndexTrackingAction;

it('resolves ResetVectorIndexTrackingAction from the container', function () {
    expect(app(ResetVectorIndexTrackingAction::class))->toBeInstanceOf(ResetVectorIndexTrackingAction::class);
});

it('covers ResetVectorIndexTrackingAction behavior')->todo();
