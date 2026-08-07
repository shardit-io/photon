<?php

namespace Init\Comment\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Init\Comment\Enums\CommentStatus;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Comment extends Model implements HasMedia
{
    use HasUuids;
    use InteractsWithMedia;

    protected $table = 'comments';

    protected $fillable = [
        'subject_type',
        'subject_id',
        'parent_id',
        'actor_type',
        'actor_id',
        'author_name',
        'author_email',
        'rating',
        'content',
        'meta',
        'status',
        'published_at',
    ];

    protected $casts = [
        'rating' => 'integer',
        'meta' => 'array',
        'published_at' => 'datetime',
        'status' => CommentStatus::class,
    ];

    protected static function booted(): void
    {
        static::saving(function (Comment $comment): void {
            if (
                $comment->status === CommentStatus::PUBLISHED
                && blank($comment->published_at)
            ) {
                $comment->published_at = now();
            }
        });
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('status', CommentStatus::PUBLISHED->value)
            ->where(function (Builder $builder): void {
                $builder
                    ->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            });
    }

    public function scopeTopLevel(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('images')
            ->useDisk('public');
    }
}
