<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Migration;

use DateTimeImmutable;
use LogicException;

final class LegacyImportAppend
{
    private function __construct(
        public readonly string $aggregateType,
        public readonly string $aggregateId,
        public readonly LegacyRecordIdentity $identity,
        public readonly LegacyDataImportedEvent $event,
        public readonly ?int $expectedAggregateVersion = null,
        public readonly ?DateTimeImmutable $effectiveAt = null,
        public readonly ?DateTimeImmutable $recordedAt = null,
        public readonly array $context = [],
        public readonly ?LegacyRecordIdentity $eventIdentity = null,
    ) {
        if (trim($this->aggregateType) === '') {
            throw new LogicException('Legacy import append aggregate type must be a non-empty string.');
        }

        if (trim($this->aggregateId) === '') {
            throw new LogicException('Legacy import append aggregate id must be a non-empty string.');
        }
    }

    public static function forEvent(
        string $aggregateType,
        string $aggregateId,
        LegacyRecordIdentity $identity,
        LegacyDataImportedEvent $event,
        ?int $expectedAggregateVersion = null,
        ?DateTimeImmutable $effectiveAt = null,
        ?DateTimeImmutable $recordedAt = null,
        array $context = [],
        ?LegacyRecordIdentity $eventIdentity = null,
    ): self {
        return new self(
            aggregateType: $aggregateType,
            aggregateId: $aggregateId,
            identity: $identity,
            event: $event,
            expectedAggregateVersion: $expectedAggregateVersion,
            effectiveAt: $effectiveAt,
            recordedAt: $recordedAt,
            context: $context,
            eventIdentity: $eventIdentity,
        );
    }

    public function resolvedEventIdentity(): LegacyRecordIdentity
    {
        return $this->eventIdentity ?? $this->identity;
    }
}
