<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use DateTimeImmutable;

final class ProjectorDispatchContext
{
    public function __construct(
        public readonly ?string $releaseId,
        public readonly string $aggregateType,
        public readonly string $aggregateId,
        public readonly int $aggregateVersion,
        public readonly DateTimeImmutable $recordedAt,
    ) {}
}
