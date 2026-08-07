<?php

namespace Init\Parties\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $party_id
 * @property string $organization_type
 * @property string|null $short_name
 * @property string $full_legal_name
 * @property string|null $country_code
 * @property array<array-key, mixed>|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Init\Parties\Models\Party $party
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyOrganizationProfile newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyOrganizationProfile newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyOrganizationProfile query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyOrganizationProfile whereCountryCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyOrganizationProfile whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyOrganizationProfile whereFullLegalName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyOrganizationProfile whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyOrganizationProfile whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyOrganizationProfile whereOrganizationType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyOrganizationProfile wherePartyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyOrganizationProfile whereShortName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyOrganizationProfile whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class PartyOrganizationProfile extends Model
{
    use HasUuids;

    protected $table = 'party_organization_profiles';

    protected $fillable = [
        'party_id',
        'organization_type',
        'short_name',
        'full_legal_name',
        'country_code',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('logo')
            ->singleFile()
            ->useDisk('public');
    }
}
