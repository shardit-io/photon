<?php

namespace Init\Commerce\Catalog\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Init\Commerce\Catalog\Enums\CatalogOptionGroupSelectionMode;

class CatalogOptionGroup extends Model
{
    use HasUuids;

    protected $table = 'commerce_catalog_option_groups';

    protected $fillable = [
        'catalog_item_id',
        'code',
        'name',
        'selection_mode',
        'is_required',
        'min_selectable',
        'max_selectable',
        'sort_order',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'selection_mode' => CatalogOptionGroupSelectionMode::class,
            'is_required' => 'boolean',
            'min_selectable' => 'integer',
            'max_selectable' => 'integer',
            'sort_order' => 'integer',
            'meta' => 'array',
        ];
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(CatalogOption::class, 'option_group_id')
            ->orderBy('sort_order')
            ->orderBy('created_at');
    }
}
