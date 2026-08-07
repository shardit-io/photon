<?php

namespace Init\Commerce\Catalog\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogVariant extends Model
{
    use HasUuids;

    protected $table = 'commerce_catalog_variants';

    protected $fillable = [
        'parent_catalog_item_id',
        'variant_catalog_item_id',
        'code',
        'name',
        'is_default',
        'sort_order',
        'attribute_snapshot',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'sort_order' => 'integer',
            'attribute_snapshot' => 'array',
            'meta' => 'array',
        ];
    }

    public function parentCatalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'parent_catalog_item_id');
    }

    public function variantCatalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'variant_catalog_item_id');
    }
}
