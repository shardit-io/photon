<?php

use Init\Review\Actions\SyncReviewRatingAction;

it('resolves SyncReviewRatingAction from the container', function () {
    expect(app(SyncReviewRatingAction::class))->toBeInstanceOf(SyncReviewRatingAction::class);
});

it('covers SyncReviewRatingAction behavior')->todo();
