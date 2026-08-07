<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Support;

use DateTimeImmutable;

final readonly class DocumentBodyBackfillProjectionRepair
{
    public function __construct(
        public string $aggregateId,
        public int $aggregateVersion,
        public string $locale,
        public string $eventId,
        public string $snapshotUrl,
        public int $sizeBytes,
        public string $checksum,
        public DateTimeImmutable $recordedAt,
        public ?string $correlationId,
        public bool $isLegacy,
    ) {}
}
