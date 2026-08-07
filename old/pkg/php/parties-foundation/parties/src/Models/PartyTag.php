<?php

namespace Init\Parties\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $name
 * @property array<array-key, mixed>|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Init\Parties\Models\PartyTagAssignment> $assignments
 * @property-read int|null $assignments_count
 * @property-read \Init\Parties\Models\PartyTagAssignment|null $pivot
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Init\Parties\Models\Party> $parties
 * @property-read int|null $parties_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTag newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTag newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTag query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTag whereCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTag whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTag whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTag whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTag whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyTag whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class PartyTag extends Model
{
    use HasUuids;

    protected $table = 'party_tags';

    protected $fillable = [
        'code',
        'name',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function assignments(): HasMany
    {
        return $this->hasMany(PartyTagAssignment::class, 'tag_id');
    }

    public function parties(): BelongsToMany
    {
        return $this->belongsToMany(
            Party::class,
            'party_tag_assignments',
            'tag_id',
            'party_id'
        )->using(PartyTagAssignment::class)
            ->withPivot('id')
            ->withTimestamps();
    }
}
