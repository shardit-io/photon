<?php

namespace Init\Review\Observers;

use Init\Review\Actions\SyncReviewRatingAction;
use Init\Review\Models\Review;

class ReviewObserver
{
    public function saved(Review $review): void
    {
        app(SyncReviewRatingAction::class)->handle(
            $review->subject_type,
            $review->subject_id,
        );

        if (! $review->wasChanged(['subject_type', 'subject_id'])) {
            return;
        }

        app(SyncReviewRatingAction::class)->handle(
            $review->getOriginal('subject_type'),
            $review->getOriginal('subject_id'),
        );
    }

    public function deleted(Review $review): void
    {
        app(SyncReviewRatingAction::class)->handle(
            $review->subject_type,
            $review->subject_id,
        );
    }
}
