<?php

declare(strict_types=1);

namespace Init\Settings\Models;

use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

/**
 * @property string $id
 * @property array<string, mixed> $payload
 * @property int $current_aggregate_version
 * @property int $schema_version
 * @property mixed $created_at
 * @property mixed $updated_at
 */
class SettingsView extends Model
{
    use ReadOnlyProjection;

    protected $table = 'settings_views';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'current_aggregate_version' => 'integer',
        'schema_version' => 'integer',
    ];

    public function getVersionAttribute(): int
    {
        return (int) ($this->current_aggregate_version ?? 0);
    }
}
