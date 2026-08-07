<?php

namespace Init\Parties\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $party_id
 * @property string $type
 * @property string $value
 * @property string $normalized_value
 * @property string|null $country_code
 * @property string|null $issuer
 * @property \Illuminate\Support\Carbon|null $issued_at
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property bool $is_primary
 * @property array<array-key, mixed>|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Init\Parties\Models\Party $party
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier whereCountryCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier whereExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier whereIsPrimary($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier whereIssuedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier whereIssuer($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier whereNormalizedValue($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier wherePartyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyIdentifier whereValue($value)
 * @mixin \Eloquent
 */
class PartyIdentifier extends Model
{
    use HasUuids;

    protected $table = 'party_identifiers';

    protected $fillable = [
        'party_id',
        'type',
        'value',
        'normalized_value',
        'country_code',
        'issuer',
        'issued_at',
        'expires_at',
        'is_primary',
        'meta',
    ];

    protected $casts = [
        'issued_at' => 'date',
        'expires_at' => 'date',
        'is_primary' => 'boolean',
        'meta' => 'array',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }
}
