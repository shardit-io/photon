<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

interface UpcastsMetadata
{
    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $payloadBefore
     * @param  array<string, mixed>  $payloadAfter
     * @return array<string, mixed>
     */
    public function upcastMetadata(array $metadata, array $payloadBefore, array $payloadAfter, int $fromVersion): array;
}
