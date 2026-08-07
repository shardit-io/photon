<?php

namespace Init\Comment\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CommentRating extends Model
{
    use HasUuids;

    protected $table = 'comment_ratings';

    protected $fillable = [
        'subject_type',
        'subject_id',
        'comments_count',
        'average_rating',
    ];

    protected $casts = [
        'comments_count' => 'integer',
        'average_rating' => 'decimal:2',
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
