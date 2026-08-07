<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Views;

use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

class ProfileRevisionView extends Model
{
    use ReadOnlyProjection;

    protected $table = 'photon_profile_revision_views';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'parents' => 'array',
        'actor' => 'array',
        'change_summary' => 'array',
        'tree' => 'array',
        'recorded_at' => 'immutable_datetime',
        'imported_at' => 'immutable_datetime',
    ];
}
