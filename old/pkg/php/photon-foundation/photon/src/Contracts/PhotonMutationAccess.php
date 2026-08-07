<?php

declare(strict_types=1);

namespace Init\Photon\Contracts;

interface PhotonMutationAccess
{
    public function authorize(string $documentKey): string;
}
