<?php

namespace Init\Parties\Listing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartyListingTranslation extends Model
{
    protected $touches = [
        'partyListing',
    ];

    protected $fillable = [
        'locale',
        'display_name',
        'description',
    ];

    public function partyListing(): BelongsTo
    {
        return $this->belongsTo(PartyListing::class);
    }
}
