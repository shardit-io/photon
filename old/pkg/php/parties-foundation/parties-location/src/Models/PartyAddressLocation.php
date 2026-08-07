<?php

namespace Init\Parties\Location\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Init\Locations\Models\Location;
use Init\Parties\Models\PartyAddress;

/**
 * @property string $id
 * @property string $party_address_id
 * @property string $loc_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Location $location
 * @property-read PartyAddress $partyAddress
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddressLocation newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddressLocation newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddressLocation query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddressLocation whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddressLocation whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddressLocation whereLocId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddressLocation wherePartyAddressId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddressLocation whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class PartyAddressLocation extends Model
{
    use HasUuids;

    protected $table = 'party_address_locations';

    protected $fillable = [
        'party_address_id',
        'loc_id',
    ];

    public function partyAddress(): BelongsTo
    {
        return $this->belongsTo(PartyAddress::class, 'party_address_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'loc_id');
    }
}
