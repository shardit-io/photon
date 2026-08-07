<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Init\Commerce\Catalog\Enums\CatalogInventoryMode;
use Init\Commerce\Catalog\Enums\CatalogItemStatus;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Enums\CatalogPricingSource;
use Init\Photon\VersionedState\ReadOnlyProjection;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class CatalogItem extends Model implements HasMedia
{
    use InteractsWithMedia;
    use ReadOnlyProjection;

    protected $table = 'commerce_catalog_items';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    private const LIVE_PROJECTION_SCOPE = 'live_projection';

    protected static function booted(): void
    {
        static::addGlobalScope(self::LIVE_PROJECTION_SCOPE, function (Builder $query): void {
            static::applyLiveProjectionConstraint($query);
        });
    }

    protected function casts(): array
    {
        return [
            'type' => CatalogItemType::class,
            'status' => CatalogItemStatus::class,
            'current_payload' => 'array',
            'draft_payload' => 'array',
            'release_payload' => 'array',
            'base_price_amount' => 'integer',
            'manual_price_amount' => 'integer',
            'effective_price_amount' => 'integer',
            'pricing_source' => CatalogPricingSource::class,
            'inventory_mode' => CatalogInventoryMode::class,
            'service_duration_minutes' => 'integer',
            'meta' => 'array',
            'current_aggregate_version' => 'integer',
            'draft_aggregate_version' => 'integer',
            'release_aggregate_version' => 'integer',
            'draft_stale_since' => 'immutable_datetime',
            'schema_version' => 'integer',
        ];
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->liveProjection()
            ->whereNotNull('current_payload')
            ->where('status', CatalogItemStatus::ACTIVE->value);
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

    public function optionGroups(): HasMany
    {
        return $this->hasMany(CatalogOptionGroup::class, 'catalog_item_id')
            ->orderBy('sort_order')
            ->orderBy('created_at');
    }

    public function variantLinks(): HasMany
    {
        return $this->hasMany(CatalogVariant::class, 'parent_catalog_item_id')
            ->orderBy('sort_order')
            ->orderBy('created_at');
    }

    public function parentVariantLinks(): HasMany
    {
        return $this->hasMany(CatalogVariant::class, 'variant_catalog_item_id');
    }

    public function isTracked(): bool
    {
        return $this->inventory_mode === CatalogInventoryMode::TRACKED;
    }

    public function hasVariants(): bool
    {
        return $this->variantLinks()->exists();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')
            ->useDisk('public')
            ->singleFile();
    }

    public function getVersionAttribute(): int
    {
        return max(
            (int) ($this->draft_aggregate_version ?? 0),
            (int) ($this->current_aggregate_version ?? 0),
            (int) ($this->release_aggregate_version ?? 0),
        );
    }

    protected function itemType(): Attribute
    {
        return Attribute::get(
            fn (): ?string => $this->type?->value,
        );
    }

    protected function basePrice(): Attribute
    {
        return Attribute::get(
            fn (): int => (int) $this->base_price_amount,
        );
    }

    protected function publicPrice(): Attribute
    {
        return Attribute::get(
            fn (): int => (int) $this->effective_price_amount,
        );
    }

    protected function tracked(): Attribute
    {
        return Attribute::get(
            fn (): bool => $this->isTracked(),
        );
    }

    protected function hasConfigurableOptions(): Attribute
    {
        return Attribute::get(
            fn (): bool => $this->optionGroups()->exists() || $this->variantLinks()->exists(),
        );
    }

    private static function applyLiveProjectionConstraint(Builder $builder): void
    {
        $builder->where(function (Builder $query): void {
            $query
                ->whereNotNull('current_payload')
                ->orWhereNotNull('draft_payload')
                ->orWhere(function (Builder $legacy): void {
                    $legacy
                        ->whereNull('current_payload')
                        ->whereNull('draft_payload')
                        ->whereNull('release_payload');
                });
        });
    }
}
