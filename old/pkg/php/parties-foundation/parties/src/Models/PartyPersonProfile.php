<?php

namespace Init\Parties\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $party_id
 * @property string $first_name
 * @property string $last_name
 * @property string|null $middle_name
 * @property \Illuminate\Support\Carbon|null $birth_date
 * @property string|null $citizenship_country_code
 * @property array<array-key, mixed>|null $meta
 * @property string|null $gender
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Init\Parties\Models\Party $party
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile whereBirthDate($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile whereCitizenshipCountryCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile whereFirstName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile whereGender($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile whereLastName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile whereMiddleName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile wherePartyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyPersonProfile whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class PartyPersonProfile extends Model
{
    use HasUuids;

    protected $table = 'party_person_profiles';

    protected $fillable = [
        'party_id',
        'first_name',
        'last_name',
        'middle_name',
        'birth_date',
        'citizenship_country_code',
        'meta',
        'gender',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'meta' => 'array',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }
}
