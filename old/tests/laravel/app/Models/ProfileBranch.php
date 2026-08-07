<?php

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
 * @package App\Models
 */
class ProfileBranch extends WebsiteProfileBranch
{
    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'photon_profile_branches';

    // Base model constraints from the parent class prevent direct writes, forcing queries through this projection.
}
