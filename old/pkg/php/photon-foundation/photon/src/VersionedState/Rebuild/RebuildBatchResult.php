<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Rebuild;

use DateTimeImmutable;

final readonly class RebuildBatchResult
{
    public function __construct(
        public ?int $sourceHeadAppendOrder,
        public ?DateTimeImmutable $sourceHeadRecordedAt,
        public ?int $appliedAppendOrder,
        public ?DateTimeImmutable $appliedRecordedAt,
        public int $processedEvents = 0,
        public bool $caughtUp = false,
    ) {}
}
