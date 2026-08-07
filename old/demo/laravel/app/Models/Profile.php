<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Init\Photon\Profiles\Models\WebsiteProfile;

/**
 * Class Profile
 *
 * Represents a user profile projection in the database.
 * Extends the package-level WebsiteProfile class, maintaining its fields and casts
 * while overriding the branches relationship to resolve to the localized ProfileBranch subclass.
 *
 * Direct database write operations on this model are guarded at runtime by the
 * inherited ReadOnlyProjection trait outside an active ProjectorContext.
 */
class Profile extends WebsiteProfile
{
    /**
     * Get the branches associated with the profile.
     * Overrides the parent relation to target the local ProfileBranch subclass.
     *
     * @return HasMany
     */
    public function branches(): HasMany
    {
        return $this->hasMany(ProfileBranch::class, 'profile_id');
    }
}
