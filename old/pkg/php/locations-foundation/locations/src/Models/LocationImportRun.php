<?php

namespace Init\Locations\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LocationImportRun extends Model
{
    use HasUuids;

    protected $table = 'location_import_runs';

    protected $fillable = [
        'country_code',
        'source_url',
        'extract_path',
        'raw_schema',
        'raw_prefix',
        'status',
        'started_at',
        'finished_at',
        'meta',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'meta' => 'array',
    ];
}
