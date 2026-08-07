<?php

namespace Init\Comment\Services;

use Init\Comment\Enums\CommentStatus;
use Init\Comment\Models\Comment;
use Init\Comment\Models\CommentRating;

class CommentRatingAggregator
{
    public function sync(Comment $comment): void
    {
        $stats = Comment::query()
            ->where('subject_type', $comment->subject_type)
            ->where('subject_id', $comment->subject_id)
            ->whereNull('parent_id')
            ->where('status', CommentStatus::PUBLISHED->value)
            ->whereNotNull('rating')
            ->selectRaw('COUNT(*) as aggregate_count, AVG(rating) as aggregate_avg')
            ->first();

        CommentRating::query()->updateOrCreate(
            [
                'subject_type' => $comment->subject_type,
                'subject_id' => $comment->subject_id,
            ],
            [
                'comments_count' => (int) ($stats?->aggregate_count ?? 0),
                'average_rating' => round((float) ($stats?->aggregate_avg ?? 0), 2),
            ],
        );
    }
}
