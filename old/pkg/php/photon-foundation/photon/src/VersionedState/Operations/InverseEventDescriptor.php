<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Serializer;

final readonly class InverseEventDescriptor
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $aggregateType,
        public string $aggregateId,
        public string $eventType,
        public array $payload,
        public string $sourceEventId,
        public int $sourceAggregateVersion,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'aggregate_type' => $this->aggregateType,
            'aggregate_id' => $this->aggregateId,
            'event_type' => $this->eventType,
            'payload' => $this->payload,
            'source_event_id' => $this->sourceEventId,
            'source_aggregate_version' => $this->sourceAggregateVersion,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            aggregateType: (string) ($data['aggregate_type'] ?? ''),
            aggregateId: (string) ($data['aggregate_id'] ?? ''),
            eventType: (string) ($data['event_type'] ?? ''),
            payload: is_array($data['payload'] ?? null) ? $data['payload'] : [],
            sourceEventId: (string) ($data['source_event_id'] ?? ''),
            sourceAggregateVersion: (int) ($data['source_aggregate_version'] ?? 0),
        );
    }

    public function toEvent(Serializer $serializer): Event
    {
        /** @var class-string<Event> $eventType */
        $eventType = $this->eventType;

        return $serializer->fromArray([
            'event_type' => $eventType,
            'schema_version' => $eventType::schemaVersion(),
            'payload' => $this->payload,
            'metadata' => [
                'restored_from' => $this->sourceEventId,
            ],
        ], $eventType)->withMetadata(new EventMetadata(restoredFrom: $this->sourceEventId));
    }
}
