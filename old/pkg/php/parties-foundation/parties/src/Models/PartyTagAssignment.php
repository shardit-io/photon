<?php

namespace Init\Parties\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $party_id
 * @property string $tag_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Init\Parties\Models\Party $party
 * @property-read \Init\Parties\Models\PartyTag $tag
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTagAssignment newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTagAssignment newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTagAssignment query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTagAssignment whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTagAssignment whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTagAssignment wherePartyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTagAssignment whereTagId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTagAssignment whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class PartyTagAssignment extends Pivot
{
    use HasUuids;

    protected $table = 'party_tag_assignments';

    protected $fillable = [
        'party_id',
        'tag_id',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }

    public function tag(): BelongsTo
    {
        return $this->belongsTo(PartyTag::class, 'tag_id');
    }
}
