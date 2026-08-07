<?php

namespace Init\Photon\Profiles\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Init\Photon\VersionedState\ReadOnlyProjection;

class WebsiteProfile extends Model
{
    use HasUuids;
    use ReadOnlyProjection;

    protected $table = 'photon_profiles';

    protected $fillable = [
        'key',
        'name',
        'status',
        'active_branch',
        'main_branch_locked',
        'source',
        'meta',
    ];

    protected $casts = [
        'main_branch_locked' => 'boolean',
        'source' => 'array',
        'meta' => 'array',
    ];

    public function branches(): HasMany
    {
        return $this->hasMany(WebsiteProfileBranch::class, 'profile_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(WebsiteProfileRevision::class, 'profile_id');
    }
}

