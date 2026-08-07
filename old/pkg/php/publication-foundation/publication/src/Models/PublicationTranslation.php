<?php

namespace Init\Publication\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Init\Photon\VersionedState\ReadOnlyProjection;

class PublicationTranslation extends Model
{
    use ReadOnlyProjection;

    protected $fillable = [
        'publication_id',
        'locale',
        'title',
        'excerpt',
        'content',
    ];

    protected $casts = [
        'content' => 'array',
    ];

    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }
}
