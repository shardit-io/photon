<?php

namespace App\Photon;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Init\Auth\Helpers\AuthHelper;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Profile\Branches\ProfileBranchProjectionReader;

class AppPhotonAuthorizer implements PhotonAuthorizer
{
    public function __construct(
        private readonly ProfileBranchProjectionReader $profileBranchProjectionReader,
    ) {}

    public function canManage(Request $request, string $documentKey): bool
    {
        $user = $request->user();

        if ($user === null) {
            $guard = Auth::guard('sanctum');

            if (method_exists($guard, 'setRequest')) {
                $guard->setRequest($request);
            }

            $user = $guard->user();
        }

        if ($user === null) {
            return false;
        }

        if ($user->hasRole('admin') || $user->can(AuthHelper::suPermission())) {
            return true;
        }

        if (str_starts_with($documentKey, 'profile:')) {
            $profileId = substr($documentKey, 8);

            try {
                $branch = $this->profileBranchProjectionReader->branch($profileId, 'main');
                $createdBy = is_array($branch) && is_array($branch['created_by'] ?? null)
                    ? $branch['created_by']
                    : [];

                if (isset($createdBy['id']) && (string) $createdBy['id'] === (string) $user->id) {
                    return true;
                }
            } catch (\Throwable $e) {
                return false;
            }
        }

        return false;
    }
}
