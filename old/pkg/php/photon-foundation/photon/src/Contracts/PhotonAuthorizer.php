<?php

namespace Init\Photon\Contracts;

use Illuminate\Http\Request;

interface PhotonAuthorizer
{
    public function canManage(Request $request, string $documentKey): bool;
}
