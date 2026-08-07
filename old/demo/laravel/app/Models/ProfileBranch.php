<?php

declare(strict_types=1);

namespace App\Models;

use Init\Photon\Profiles\Models\WebsiteProfileBranch;

/**
 * Class ProfileBranch
 *
 * Represents a profile branch projection in the database.
 * This model is read-only and extends WebsiteProfileBranch, which
 * prevents direct Eloquent writes (inserts, updates, deletes) by throwing
 * a ProfileBranchDirectWritesForbiddenException.
 *
 * Verified and established under initiatives slice-c95c6f4b7d2b and round 1 executor stage.
 */
class ProfileBranch extends WebsiteProfileBranch
{
    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'photon_profile_branches';

    // Base model constraints from the parent class prevent direct Eloquent write operations.
    // All inserts, updates, and deletes are forbidden at this level.
}
