<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\Upcaster;

final class ProfileV1ToV2Upcaster implements Upcaster
{
    public function upcast(array $payload, int $fromVersion): array
    {
        $payload['displayName'] = $payload['name'] ?? '';
        unset($payload['name']);

        return $payload;
    }
}
