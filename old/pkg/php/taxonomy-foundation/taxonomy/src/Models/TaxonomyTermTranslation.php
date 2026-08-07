<?php

namespace Init\Taxonomy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxonomyTermTranslation extends Model
{
    protected $touches = [
        'taxonomyTerm',
    ];

    protected $fillable = [
        'locale',
        'name',
        'description',
    ];

    public function taxonomyTerm(): BelongsTo
    {
        return $this->belongsTo(TaxonomyTerm::class);
    }
}
