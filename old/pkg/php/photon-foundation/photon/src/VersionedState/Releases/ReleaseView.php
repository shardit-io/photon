<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Init\Photon\VersionedState\ReadOnlyProjection;

final class ReleaseView extends Model
{
    use ReadOnlyProjection;

    protected $table = 'releases';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'scheduled_for' => 'datetime',
            'published_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'aggregate_version' => 'integer',
            'published_manifest' => 'array',
        ];
    }

    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'release_dependencies',
            'release_id',
            'depends_on_release_id',
        );
    }

    public function contents(): HasMany
    {
        return $this->hasMany(ReleaseContentsProjection::class, 'release_id', 'id')
            ->orderBy('aggregate_type')
            ->orderBy('aggregate_id');
    }

    public function getVersionAttribute(): int
    {
        return max(0, (int) ($this->aggregate_version ?? 0));
    }
}
