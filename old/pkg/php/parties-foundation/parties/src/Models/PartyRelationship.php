<?php

namespace Init\Parties\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $from_party_id
 * @property string $to_party_id
 * @property string $type
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $started_at
 * @property \Illuminate\Support\Carbon|null $ended_at
 * @property array<array-key, mixed>|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Init\Parties\Models\Party $fromParty
 * @property-read \Init\Parties\Models\Party $toParty
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyRelationship newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyRelationship newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyRelationship query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyRelationship whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyRelationship whereEndedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyRelationship whereFromPartyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyRelationship whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyRelationship whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyRelationship whereStartedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyRelationship whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyRelationship whereToPartyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyRelationship whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyRelationship whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class PartyRelationship extends Model
{
    use HasUuids;

    protected $table = 'party_relationships';

    protected $fillable = [
        'from_party_id',
        'to_party_id',
        'type',
        'status',
        'started_at',
        'ended_at',
        'meta',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'meta' => 'array',
    ];

    public function fromParty(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'from_party_id');
    }

    public function toParty(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'to_party_id');
    }
}
