<?php

namespace Init\Commerce\Catalog\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogOption extends Model
{
    use HasUuids;

    protected $table = 'commerce_catalog_options';

    protected $fillable = [
        'option_group_id',
        'code',
        'name',
        'sku',
        'price_adjustment_amount',
        'duration_adjustment_minutes',
        'is_active',
        'sort_order',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'price_adjustment_amount' => 'integer',
            'duration_adjustment_minutes' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'meta' => 'array',
        ];
    }

    public function optionGroup(): BelongsTo
    {
        return $this->belongsTo(CatalogOptionGroup::class, 'option_group_id');
    }
}
