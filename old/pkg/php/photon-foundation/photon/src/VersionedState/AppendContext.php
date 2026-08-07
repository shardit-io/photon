<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use DateTimeImmutable;

final class AppendContext
{
    public function __construct(
        public readonly ?string $releaseId = null,
        public readonly ?string $operationId = null,
        public readonly ?DateTimeImmutable $effectiveAt = null,
        public readonly ?DateTimeImmutable $recordedAt = null,
    ) {}
}
