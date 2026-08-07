<?php

declare(strict_types=1);

namespace Init\Publication\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Init\Photon\VersionedState\ReadOnlyProjection;

class PublicationSummary extends Model
{
    use ReadOnlyProjection;

    protected $table = 'publication_summaries';

    protected $primaryKey = 'publication_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'published_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'current_aggregate_version' => 'integer',
        'draft_aggregate_version' => 'integer',
        'membership_aggregate_version' => 'integer',
    ];

    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class, 'publication_id');
    }

    public function terms(): HasMany
    {
        return $this->hasMany(PublicationSummaryTerm::class, 'publication_id', 'publication_id');
    }

    public function categories(): HasMany
    {
        return $this->terms()->where('kind', PublicationSummaryTerm::KIND_CATEGORY);
    }

    public function tags(): HasMany
    {
        return $this->terms()->where('kind', PublicationSummaryTerm::KIND_TAG);
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('status', 'published')
            ->where(function (Builder $builder): void {
                $builder
                    ->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            });
    }
}
