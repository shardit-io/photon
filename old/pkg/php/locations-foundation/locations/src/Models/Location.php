<?php

namespace Init\Locations\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    use HasUuids;

    protected $table = 'locations';

    protected $fillable = [
        'country_id',
        'parent_id',
        'type',
        'source',
        'name',
        'native_name',
        'slug',
        'canonical_slug',
        'osm_type',
        'osm_id',
        'admin_level',
        'place_type',
        'is_searchable',
        'is_active',
        'center_lat',
        'center_lng',
        'meta',
    ];

    protected $casts = [
        'admin_level' => 'integer',
        'is_searchable' => 'boolean',
        'is_active' => 'boolean',
        'center_lat' => 'decimal:7',
        'center_lng' => 'decimal:7',
        'meta' => 'array',
    ];

    protected $hidden = [
        'center',
        'geom',
    ];

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function scopeSearchable(Builder $query): Builder
    {
        return $query->where('is_searchable', true)->where('is_active', true);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(LocationCountry::class, 'country_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
