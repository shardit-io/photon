<?php

namespace Init\Photon\Authorization;

use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;

class DenyAllPhotonAuthorizer implements PhotonAuthorizer
{
    public function canManage(Request $request, string $documentKey): bool
    {
        return false;
    }
}
