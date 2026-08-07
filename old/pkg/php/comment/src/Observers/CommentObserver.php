<?php

namespace Init\Comment\Observers;

use Init\Comment\Models\Comment;
use Init\Comment\Services\CommentRatingAggregator;

class CommentObserver
{
    public function __construct(
        private readonly CommentRatingAggregator $commentRatingAggregator,
    ) {}

    public function saved(Comment $comment): void
    {
        $this->commentRatingAggregator->sync($comment);
    }

    public function deleted(Comment $comment): void
    {
        $this->commentRatingAggregator->sync($comment);
    }
}
