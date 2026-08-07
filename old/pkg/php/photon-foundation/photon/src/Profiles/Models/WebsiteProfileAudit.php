<?php

declare(strict_types=1);

namespace Init\Photon\Profiles\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

class WebsiteProfileAudit extends Model
{
    use HasUuids;
    use ReadOnlyProjection;

    protected $table = 'photon_profile_audits';

    protected $fillable = [
        'profile_id',
        'event',
        'actor',
        'payload',
    ];

    protected $casts = [
        'actor' => 'array',
        'payload' => 'array',
    ];
}
