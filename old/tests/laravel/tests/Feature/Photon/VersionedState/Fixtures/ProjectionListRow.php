<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

final class ProjectionListRow extends Model
{
    use ReadOnlyProjection;

    protected $table = 'projection_list_rows';

    protected $primaryKey = 'profile_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];
}
