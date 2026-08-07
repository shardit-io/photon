<?php

namespace Init\Review\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ReviewRating extends Model
{
    use HasUuids;

    protected $table = 'review_review_ratings';

    protected $fillable = [
        'subject_type',
        'subject_id',
        'reviews_count',
        'rating_sum',
        'average_rating',
    ];

    protected $casts = [
        'reviews_count' => 'integer',
        'rating_sum' => 'integer',
        'average_rating' => 'decimal:2',
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
