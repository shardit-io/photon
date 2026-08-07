<?php

namespace Init\Parties\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $id
 * @property string $type
 * @property string $status
 * @property array<array-key, mixed>|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Init\Parties\Models\PartyAddress> $addresses
 * @property-read int|null $addresses_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Init\Parties\Models\PartyCapability> $capabilities
 * @property-read int|null $capabilities_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Init\Parties\Models\PartyContact> $contacts
 * @property-read int|null $contacts_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Init\Parties\Models\PartyIdentifier> $identifiers
 * @property-read int|null $identifiers_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Init\Parties\Models\PartyRelationship> $incomingRelationships
 * @property-read int|null $incoming_relationships_count
 * @property-read \Init\Parties\Models\PartyOrganizationProfile|null $organizationProfile
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Init\Parties\Models\PartyRelationship> $outgoingRelationships
 * @property-read int|null $outgoing_relationships_count
 * @property-read \Init\Parties\Models\PartyPersonProfile|null $personProfile
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Init\Parties\Models\PartyTagAssignment> $tagAssignments
 * @property-read int|null $tag_assignments_count
 * @property-read \Init\Parties\Models\PartyTagAssignment|null $pivot
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Init\Parties\Models\PartyTag> $tags
 * @property-read int|null $tags_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Party newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Party newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Party query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Party whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Party whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Party whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Party whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Party whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Party whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Party extends Model
{
    use HasUuids;

    protected $table = 'parties';

    protected $fillable = [
        'type',
        'status',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function personProfile(): HasOne
    {
        return $this->hasOne(PartyPersonProfile::class, 'party_id');
    }

    public function organizationProfile(): HasOne
    {
        return $this->hasOne(PartyOrganizationProfile::class, 'party_id');
    }

    public function capabilities(): HasMany
    {
        return $this->hasMany(PartyCapability::class, 'party_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(PartyContact::class, 'party_id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(PartyAddress::class, 'party_id');
    }

    public function identifiers(): HasMany
    {
        return $this->hasMany(PartyIdentifier::class, 'party_id');
    }

    public function outgoingRelationships(): HasMany
    {
        return $this->hasMany(PartyRelationship::class, 'from_party_id');
    }

    public function incomingRelationships(): HasMany
    {
        return $this->hasMany(PartyRelationship::class, 'to_party_id');
    }

    public function tagAssignments(): HasMany
    {
        return $this->hasMany(PartyTagAssignment::class, 'party_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(
            PartyTag::class,
            'party_tag_assignments',
            'party_id',
            'tag_id'
        )->using(PartyTagAssignment::class)
            ->withPivot('id')
            ->withTimestamps();
    }
}
