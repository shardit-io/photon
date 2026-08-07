<?php

declare(strict_types=1);

namespace Init\Photon\Profiles\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

class ProfileTemplateFamily extends Model
{
    use HasUuids;
    use ReadOnlyProjection;

    protected $table = 'photon_profile_template_families';

    protected $fillable = ['slug', 'name', 'summary', 'meta', 'position'];

    protected $casts = [
        'meta' => 'array',
        'position' => 'integer',
    ];
}
