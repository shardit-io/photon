<?php

namespace Init\Parties\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $party_id
 * @property string $type
 * @property string|null $label
 * @property string $value
 * @property string $normalized_value
 * @property bool $is_primary
 * @property int $sort_order
 * @property array<array-key, mixed>|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Init\Parties\Models\Party $party
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact whereIsPrimary($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact whereLabel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact whereNormalizedValue($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact wherePartyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact whereSortOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyContact whereValue($value)
 * @mixin \Eloquent
 */
class PartyContact extends Model
{
    use HasUuids;

    protected $table = 'party_contacts';

    protected $fillable = [
        'party_id',
        'type',
        'label',
        'value',
        'normalized_value',
        'is_primary',
        'sort_order',
        'meta',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'sort_order' => 'integer',
        'meta' => 'array',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }
}
