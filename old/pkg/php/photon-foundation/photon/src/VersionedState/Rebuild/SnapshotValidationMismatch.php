<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Rebuild;

final readonly class SnapshotValidationMismatch
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public string $subjectType,
        public string $subjectId,
        public string $snapshotHash,
        public string $replayHash,
        public array $details = [],
    ) {}
}
