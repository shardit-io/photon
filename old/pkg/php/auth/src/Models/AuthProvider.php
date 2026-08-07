<?php

namespace Init\Auth\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @mixin IdeHelperAuthProvider
 * @property string $id
 * @property string $user_id
 * @property string $provider
 * @property string $provider_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property-read \Init\Auth\Models\User $user
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AuthProvider newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AuthProvider newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AuthProvider query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AuthProvider whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AuthProvider whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AuthProvider whereProvider($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AuthProvider whereProviderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AuthProvider whereUserId($value)
 * @mixin \Eloquent
 */
class AuthProvider extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'provider',
        'provider_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
