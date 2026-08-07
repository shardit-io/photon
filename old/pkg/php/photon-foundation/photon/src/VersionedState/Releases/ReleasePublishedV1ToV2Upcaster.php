<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Init\Photon\VersionedState\Upcaster;

final class ReleasePublishedV1ToV2Upcaster implements Upcaster
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function upcast(array $payload, int $fromVersion): array
    {
        return [
            'manifest' => ['entries' => []],
            'publishedAt' => $payload['publishedAt'] ?? null,
        ];
    }
}
