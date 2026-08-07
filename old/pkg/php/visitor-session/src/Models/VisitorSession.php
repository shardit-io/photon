<?php

namespace Init\VisitorSession\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class VisitorSession extends Model
{
    use HasUuids;

    protected $table = 'visitor_sessions';

    protected $fillable = [
        'id',
        'last_seen_at',
        'meta',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
        'meta' => 'array',
    ];

    public $incrementing = false;

    protected $keyType = 'string';
}
