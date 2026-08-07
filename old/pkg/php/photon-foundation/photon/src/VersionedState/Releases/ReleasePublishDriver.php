<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use DateTimeImmutable;

interface ReleasePublishDriver
{
    public function publish(
        string $releaseId,
        ReleasedAggregate $aggregate,
        int $releaseVersion,
        ?DateTimeImmutable $publishedAt = null,
    ): ReleasePublishManifestEntry;
}
