<?php

declare(strict_types=1);

namespace Init\Photon\Profiles\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

class ProfileColorScheme extends Model
{
    use HasUuids;
    use ReadOnlyProjection;

    protected $table = 'photon_profile_color_schemes';

    protected $fillable = ['slug', 'name', 'tokens', 'meta', 'position'];

    protected $casts = [
        'tokens' => 'array',
        'meta' => 'array',
        'position' => 'integer',
    ];
}
