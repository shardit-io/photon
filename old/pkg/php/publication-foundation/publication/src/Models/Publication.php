<?php

namespace Init\Publication\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Init\Photon\VersionedState\ReadOnlyProjection;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Publication\Support\RichContentTextExtractor;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Models\TaxonomyTerm;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Publication extends Model implements HasMedia, TranslatableContract
{
    use InteractsWithMedia;
    use ReadOnlyProjection;
    use Translatable;

    public array $translatedAttributes = [
        'title',
        'excerpt',
        'content',
    ];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'current_payload' => 'array',
        'draft_payload' => 'array',
        'release_payload' => 'array',
        'meta' => 'array',
        'published_at' => 'datetime',
        'draft_stale_since' => 'datetime',
        'archived_at' => 'datetime',
        'current_aggregate_version' => 'integer',
        'draft_aggregate_version' => 'integer',
        'release_aggregate_version' => 'integer',
        'schema_version' => 'integer',
        'status' => PublicationStatus::class,
    ];

    private const LIVE_PROJECTION_SCOPE = 'live_projection';

    protected static function booted(): void
    {
        static::addGlobalScope(self::LIVE_PROJECTION_SCOPE, function (Builder $query): void {
            static::applyLiveProjectionConstraint($query);
        });
    }

    public function terms(): MorphToMany
    {
        return $this->morphToMany(
            TaxonomyTerm::class,
            'termable',
            'termables',
            'termable_id',
            'taxonomy_term_id',
        );
    }

    public function categories(): MorphToMany
    {
        return $this->terms()->whereIn(
            'taxonomy_terms.taxonomy_id',
            Taxonomy::query()
                ->select('id')
                ->whereIn('code', PublicationEntityRegistry::categoryTaxonomyCodes())
        );
    }

    public function tags(): MorphToMany
    {
        return $this->terms()->whereIn(
            'taxonomy_terms.taxonomy_id',
            Taxonomy::query()
                ->select('id')
                ->whereIn('code', PublicationEntityRegistry::tagTaxonomyCodes())
        );
    }

    public function summary(): HasOne
    {
        return $this->hasOne(PublicationSummary::class, 'publication_id');
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->liveProjection()
            ->withTranslation()
            ->where('status', PublicationStatus::PUBLISHED->value)
            ->where(function (Builder $builder): void {
                $builder
                    ->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            });
    }

    public function scopeLiveProjection(Builder $query): Builder
    {
        $query->withoutGlobalScope(self::LIVE_PROJECTION_SCOPE);
        static::applyLiveProjectionConstraint($query);

        return $query;
    }

    public function scopeWithReleasePlaceholders(Builder $query): Builder
    {
        return $query->withoutGlobalScope(self::LIVE_PROJECTION_SCOPE);
    }

    public static function liveQuery(): Builder
    {
        return (new static())->newQuery();
    }

    public function contentText(): string
    {
        return RichContentTextExtractor::extract($this->content);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('preview_image')
            ->useDisk('public')
            ->singleFile();
    }

    private static function applyLiveProjectionConstraint(Builder $builder): void
    {
        $builder->where(function (Builder $query): void {
            $query
                ->whereNotNull('current_payload')
                ->orWhereNotNull('draft_payload');
        });
    }
}
