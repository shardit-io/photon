<?php

namespace Init\Parties\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $party_id
 * @property string $capability
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $enabled_at
 * @property \Illuminate\Support\Carbon|null $disabled_at
 * @property array<array-key, mixed>|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Init\Parties\Models\Party $party
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyCapability newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyCapability newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyCapability query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyCapability whereCapability($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyCapability whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyCapability whereDisabledAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyCapability whereEnabledAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyCapability whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyCapability whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyCapability wherePartyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyCapability whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyCapability whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class PartyCapability extends Model
{
    use HasUuids;

    protected $table = 'party_capabilities';

    protected $fillable = [
        'party_id',
        'capability',
        'status',
        'enabled_at',
        'disabled_at',
        'meta',
    ];

    protected $casts = [
        'enabled_at' => 'datetime',
        'disabled_at' => 'datetime',
        'meta' => 'array',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }
}
