<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

final class OperationView extends Model
{
    use ReadOnlyProjection;

    protected $table = 'operations';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'parameters' => 'array',
            'progress' => 'array',
            'progress_detail' => 'array',
            'reversibility' => Reversibility::class,
        ];
    }
}
