<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

final class StoredEventHydrator
{
    public function __construct(
        private readonly Serializer $serializer,
        private readonly EventTypeRegistry $types,
        private readonly UpcasterRegistry $upcasters,
    ) {}

    public function hydrate(StoredEventEnvelope $storedEvent): Event
    {
        $eventType = $storedEvent->eventType;
        $eventClass = $this->types->classFor($eventType);
        $targetVersion = $eventClass::schemaVersion();
        $payload = $storedEvent->payload;
        $metadata = $storedEvent->metadata;
        $storedIsLegacy = EventMetadata::legacyFlagFromValue($metadata['is_legacy'] ?? false);

        if (! $storedIsLegacy) {
            ['payload' => $payload, 'metadata' => $metadata] = $this->upcasters->upcastEnvelope(
                $eventType,
                $payload,
                $metadata,
                $storedEvent->schemaVersion,
                $targetVersion,
            );
        }

        return $this->serializer->fromArray([
            // Resolve aliases before handing the envelope to the serializer so
            // replay can hydrate core-owned replacements for legacy adapter
            // event_type values.
            'event_type' => $eventClass,
            'event_id' => $storedEvent->eventId,
            'schema_version' => $targetVersion,
            'payload' => $payload,
            'metadata' => $metadata,
        ], $eventClass);
    }
}
