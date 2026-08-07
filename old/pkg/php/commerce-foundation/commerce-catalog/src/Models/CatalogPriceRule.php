<?php

namespace Init\Commerce\Catalog\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Enums\CatalogPriceMarkupType;

class CatalogPriceRule extends Model
{
    use HasUuids;

    protected $table = 'commerce_catalog_price_rules';

    protected $fillable = [
        'name',
        'is_active',
        'priority',
        'item_type',
        'currency',
        'min_base_price_amount',
        'max_base_price_amount',
        'markup_type',
        'markup_value',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'item_type' => CatalogItemType::class,
            'markup_type' => CatalogPriceMarkupType::class,
            'meta' => 'array',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderByDesc('priority')
            ->orderByDesc('min_base_price_amount')
            ->orderBy('created_at');
    }

    public function calculateMarginAmount(int $baseAmount): int
    {
        return match ($this->markup_type) {
            CatalogPriceMarkupType::PERCENTAGE => (int) round($baseAmount * ((int) $this->markup_value / 10000)),
            CatalogPriceMarkupType::FIXED => (int) $this->markup_value,
        };
    }
}
