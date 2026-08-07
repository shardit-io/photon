<?php

namespace Init\View\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class View extends Model
{
    use HasUuids;

    protected $table = 'views';

    protected $fillable = [
        'subject_type',
        'subject_id',
        'actor_type',
        'actor_id',
        'visits_count',
        'first_viewed_at',
        'last_viewed_at',
    ];

    protected $casts = [
        'first_viewed_at' => 'datetime',
        'last_viewed_at' => 'datetime',
        'visits_count' => 'integer',
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
