<?php

declare(strict_types=1);

namespace Init\Photon\Authorization;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;

final class RequestPhotonMutationAccess implements PhotonMutationAccess
{
    public function __construct(
        private readonly PhotonAuthorizer $authorizer,
        private readonly Request $request,
        private readonly CurrentActorResolver $actors,
    ) {}

    public function authorize(string $documentKey): string
    {
        if (! $this->authorizer->canManage($this->request, $documentKey)) {
            throw new AuthorizationException(sprintf(
                'You are not allowed to manage [%s].',
                $documentKey,
            ));
        }

        $actor = $this->actors->resolve();

        if ($actor === null) {
            throw new AuthorizationException(sprintf(
                'Managing [%s] requires a concrete actor identity.',
                $documentKey,
            ));
        }

        return $actor;
    }
}
