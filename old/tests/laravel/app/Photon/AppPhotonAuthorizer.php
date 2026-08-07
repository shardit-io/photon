<?php

namespace App\Photon;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Init\Auth\Helpers\AuthHelper;
use Init\Photon\Contracts\PhotonAuthorizer;

class AppPhotonAuthorizer implements PhotonAuthorizer
{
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

        return $user->hasRole('admin') || $user->can(AuthHelper::suPermission());
    }
}
