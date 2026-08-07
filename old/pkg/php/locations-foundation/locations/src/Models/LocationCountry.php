<?php

namespace Init\Locations\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LocationCountry extends Model
{
    use HasUuids;

    protected $table = 'location_countries';

    protected $fillable = [
        'code',
        'name',
        'native_name',
        'flag',
        'extract_url',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class, 'country_id');
    }
}
