<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Views;

use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

class ProfileView extends Model
{
    use ReadOnlyProjection;

    protected $table = 'photon_profile_views';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'main_branch_locked' => 'boolean',
        'source' => 'array',
        'meta' => 'array',
        'latest_tree' => 'array',
        'latest_recorded_at' => 'immutable_datetime',
        'latest_imported_at' => 'immutable_datetime',
        'draft_payload' => 'array',
        'draft_aggregate_version' => 'integer',
        'draft_stale_since' => 'immutable_datetime',
    ];
}
