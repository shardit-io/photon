<?php

namespace Init\Parties\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Image\Enums\ImageDriver;
use Spatie\MediaLibrary\Conversions\Manipulations;

/**
 * @property string $id
 * @property string $party_id
 * @property string $type
 * @property bool $is_primary
 * @property string|null $label
 * @property int $sort_order
 * @property numeric|null $latitude
 * @property numeric|null $longitude
 * @property string|null $geo_country
 * @property string|null $geo_country_code
 * @property string|null $geo_region
 * @property string|null $geo_city
 * @property string|null $geo_settlement Village/hamlet/settlement from geocoder
 * @property string|null $geo_district
 * @property string|null $geo_microdistrict
 * @property string|null $geo_street
 * @property string|null $geo_house
 * @property string|null $geo_building
 * @property string|null $geo_apartment
 * @property string|null $geo_postal_code
 * @property string|null $geo_formatted_address
 * @property string|null $custom_country
 * @property string|null $custom_country_code
 * @property string|null $custom_region
 * @property string|null $custom_city
 * @property string|null $custom_settlement Village/hamlet/settlement from geocoder
 * @property string|null $custom_district
 * @property string|null $custom_microdistrict
 * @property string|null $custom_street
 * @property string|null $custom_house
 * @property string|null $custom_building
 * @property string|null $custom_apartment
 * @property string|null $custom_postal_code
 * @property string|null $custom_formatted_address
 * @property array<array-key, mixed>|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, Media> $media
 * @property-read int|null $media_count
 * @property-read \Init\Parties\Models\Party $party
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCustomApartment($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCustomBuilding($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCustomCity($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCustomCountry($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCustomCountryCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCustomDistrict($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCustomFormattedAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCustomHouse($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCustomMicrodistrict($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCustomPostalCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCustomRegion($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCustomSettlement($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereCustomStreet($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereGeoApartment($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereGeoBuilding($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereGeoCity($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereGeoCountry($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereGeoCountryCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereGeoDistrict($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereGeoFormattedAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereGeoHouse($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereGeoMicrodistrict($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereGeoPostalCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereGeoRegion($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereGeoSettlement($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereGeoStreet($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereIsPrimary($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereLabel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereLatitude($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereLongitude($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress wherePartyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereSortOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyAddress whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class PartyAddress extends Model implements HasMedia
{
    use HasUuids, InteractsWithMedia;

    protected $table = 'party_addresses';

    protected $fillable = [
        'party_id',
        'type',
        'is_primary',
        'label',
        'sort_order',
        'latitude',
        'longitude',
        'geo_country',
        'geo_country_code',
        'geo_region',
        'geo_city',
        'geo_settlement',
        'geo_district',
        'geo_microdistrict',
        'geo_street',
        'geo_house',
        'geo_building',
        'geo_apartment',
        'geo_postal_code',
        'geo_formatted_address',
        'custom_country',
        'custom_country_code',
        'custom_region',
        'custom_city',
        'custom_settlement',
        'custom_district',
        'custom_microdistrict',
        'custom_street',
        'custom_house',
        'custom_building',
        'custom_apartment',
        'custom_postal_code',
        'custom_formatted_address',
        'meta',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'sort_order' => 'integer',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'meta' => 'array',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')
            ->useDisk('public');
    }
}
