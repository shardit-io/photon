<?php

declare(strict_types=1);

namespace Init\Photon\Authorization;

use Illuminate\Auth\Access\AuthorizationException;
use Init\Photon\Contracts\PhotonMutationAccess;

final class DenyAllPhotonMutationAccess implements PhotonMutationAccess
{
    public function authorize(string $documentKey): string
    {
        throw new AuthorizationException(sprintf(
            'You are not allowed to manage [%s].',
            $documentKey,
        ));
    }
}
