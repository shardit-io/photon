<?php

namespace Init\Review\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Init\Review\Enums\ReviewStatus;

class Review extends Model
{
    use HasUuids;

    protected $table = 'review_reviews';

    protected $fillable = [
        'subject_type',
        'subject_id',
        'author_name',
        'author_email',
        'title',
        'rating',
        'content',
        'meta',
        'status',
        'published_at',
    ];

    protected $casts = [
        'meta' => 'array',
        'published_at' => 'datetime',
        'rating' => 'integer',
        'status' => ReviewStatus::class,
    ];

    protected static function booted(): void
    {
        static::saving(function (Review $review): void {
            if (
                $review->status === ReviewStatus::PUBLISHED
                && blank($review->published_at)
            ) {
                $review->published_at = now();
            }
        });
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('status', ReviewStatus::PUBLISHED->value)
            ->where(function (Builder $builder): void {
                $builder
                    ->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            });
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
