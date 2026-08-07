<?php

namespace Init\Parties\Membership\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Init\Parties\Membership\Enums\PartyUserMembershipRole;
use Init\Parties\Membership\Enums\PartyUserMembershipStatus;
use Init\Parties\Membership\Support\PartyMembershipUserConfig;
use Init\Parties\Models\Party;

/**
 * @property string $id
 * @property string $party_id
 * @property string $user_id
 * @property PartyUserMembershipRole $role
 * @property PartyUserMembershipStatus $status
 * @property array<array-key, mixed>|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Party $party
 * @property-read \Init\Auth\Models\User $user
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyUserMembership newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyUserMembership newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyUserMembership query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyUserMembership whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyUserMembership whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyUserMembership whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyUserMembership wherePartyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyUserMembership whereRole($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyUserMembership whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyUserMembership whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyUserMembership whereUserId($value)
 * @mixin \Eloquent
 */
class PartyUserMembership extends Model
{
    use HasUuids;

    protected $fillable = [
        'party_id',
        'user_id',
        'role',
        'status',
        'meta',
    ];

    protected $casts = [
        'role' => PartyUserMembershipRole::class,
        'status' => PartyUserMembershipStatus::class,
        'meta' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (PartyUserMembership $membership): void {
            $membership->status ??= PartyUserMembershipStatus::ACTIVE;
            $membership->role ??= PartyUserMembershipRole::MEMBER;
        });
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(PartyMembershipUserConfig::modelClass(), 'user_id');
    }
}
