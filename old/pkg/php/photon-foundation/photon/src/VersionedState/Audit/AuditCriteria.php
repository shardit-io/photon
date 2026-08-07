<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Audit;

use DateTimeImmutable;

final readonly class AuditCriteria
{
    public function __construct(
        public ?string $text = null,
        public ?AuditActorFilter $actor = null,
        public ?string $aggregateType = null,
        public ?string $aggregateId = null,
        public ?string $eventType = null,
        public ?DateTimeImmutable $recordedFrom = null,
        public ?DateTimeImmutable $recordedUntil = null,
        public ?string $releaseId = null,
        public ?string $operationId = null,
        public ?string $correlationId = null,
        public ?bool $isCorrection = null,
        public ?bool $isLegacyImported = null,
    ) {}

    public function hasActiveFilters(): bool
    {
        return $this->normalizedText($this->text) !== null
            || ! ($this->actor?->isEmpty() ?? true)
            || $this->normalizedText($this->aggregateType) !== null
            || $this->normalizedText($this->aggregateId) !== null
            || $this->normalizedText($this->eventType) !== null
            || $this->recordedFrom !== null
            || $this->recordedUntil !== null
            || $this->normalizedText($this->releaseId) !== null
            || $this->normalizedText($this->operationId) !== null
            || $this->normalizedText($this->correlationId) !== null
            || $this->isCorrection !== null
            || $this->isLegacyImported !== null;
    }

    private function normalizedText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
