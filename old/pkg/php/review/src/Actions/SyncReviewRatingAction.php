<?php

namespace Init\Review\Actions;

use Init\Review\Models\Review;
use Init\Review\Models\ReviewRating;

class SyncReviewRatingAction
{
    public function handle(?string $subjectType, ?string $subjectId): void
    {
        if (blank($subjectType) || blank($subjectId)) {
            return;
        }

        $reviews = Review::query()
            ->publiclyVisible()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId);

        $reviewsCount = (int) $reviews->count();

        if ($reviewsCount === 0) {
            ReviewRating::query()
                ->where('subject_type', $subjectType)
                ->where('subject_id', $subjectId)
                ->delete();

            return;
        }

        $ratingSum = (int) $reviews->sum('rating');

        ReviewRating::query()->updateOrCreate(
            [
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
            ],
            [
                'reviews_count' => $reviewsCount,
                'rating_sum' => $ratingSum,
                'average_rating' => round($ratingSum / $reviewsCount, 2),
            ],
        );
    }
}
