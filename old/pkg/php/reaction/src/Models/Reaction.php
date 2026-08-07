<?php

namespace Init\Reaction\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Init\Reaction\Enums\ReactionType;

class Reaction extends Model
{
    use HasUuids;

    protected $table = 'reactions';

    protected $fillable = [
        'subject_type',
        'subject_id',
        'actor_type',
        'actor_id',
        'value',
    ];

    protected $casts = [
        'value' => ReactionType::class,
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
