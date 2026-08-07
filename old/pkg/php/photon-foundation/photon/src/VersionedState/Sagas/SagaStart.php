<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Sagas;

use Init\Photon\VersionedState\Event;

final readonly class SagaStart
{
    public function __construct(
        private Event $event,
        private string $aggregateType,
        private string $aggregateId,
        private int $aggregateVersion,
        private ?string $operationId = null,
    ) {}

    public function eventId(): string
    {
        return $this->event->eventId;
    }

    public function eventType(): string
    {
        return $this->event::class;
    }

    public function aggregateType(): string
    {
        return $this->aggregateType;
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }

    public function aggregateVersion(): int
    {
        return $this->aggregateVersion;
    }

    public function operationId(): ?string
    {
        return $this->operationId;
    }

    public function event(): Event
    {
        return $this->event;
    }

    public function activityKey(string $activity): string
    {
        return $this->eventId().':'.$activity;
    }
}
