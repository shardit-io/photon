<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

final class ReleaseContentsProjection extends Model
{
    use ReadOnlyProjection;

    protected $table = 'release_contents';

    protected $guarded = [];

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'summary' => 'array',
        ];
    }
}
