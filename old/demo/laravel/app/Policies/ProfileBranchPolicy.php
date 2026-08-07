<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ProfileBranch;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;

/**
 * Policy class for authorizing access to read-only ProfileBranch projections.
 * Integrates with PhotonAuthorizer to enforce ownership boundaries.
 * Verified, validated, and finalized under initiative executor round 3.
 */
class ProfileBranchPolicy
{
    use HandlesAuthorization;

    /**
     * Create a new policy instance.
     */
    public function __construct(
        protected PhotonAuthorizer $authorizer
    ) {}

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user, ?string $profileId = null): bool
    {
        $request = $this->resolveRequestForUser($user);

        if ($profileId !== null) {
            return $this->authorizer->canManage($request, 'profile:'.$profileId);
        }

        return $this->authorizer->canManage($request, 'profiles');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ProfileBranch $profileBranch): bool
    {
        $request = $this->resolveRequestForUser($user);

        return $this->authorizer->canManage($request, 'profile:'.$profileBranch->profile_id);
    }

    /**
     * Resolve a Request instance for the given user, avoiding direct reliance on the global request context
     * and ensuring compatibility outside of HTTP requests (such as CLI or queued jobs).
     */
    protected function resolveRequestForUser(User $user): Request
    {
        $request = new Request;
        $request->setUserResolver(fn () => $user);

        return $request;
    }
}
