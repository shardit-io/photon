<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Crdt;

final readonly class DocumentBodySnapshotDescriptor
{
    public function __construct(
        public string $snapshotUrl,
        public int $sizeBytes,
        public string $checksum,
        public string $eventId,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): ?self
    {
        $snapshotUrl = $payload['snapshot_url'] ?? null;
        $sizeBytes = $payload['size_bytes'] ?? null;
        $checksum = $payload['checksum'] ?? null;
        $eventId = $payload['event_id'] ?? null;

        if (! is_string($snapshotUrl) || trim($snapshotUrl) === '') {
            return null;
        }

        if (! is_numeric($sizeBytes)) {
            return null;
        }

        if (! is_string($checksum) || trim($checksum) === '') {
            return null;
        }

        if (! is_string($eventId) || trim($eventId) === '') {
            return null;
        }

        return new self(
            snapshotUrl: $snapshotUrl,
            sizeBytes: (int) $sizeBytes,
            checksum: $checksum,
            eventId: $eventId,
        );
    }

    /**
     * @return array<string, scalar>
     */
    public function toArray(): array
    {
        return [
            'snapshot_url' => $this->snapshotUrl,
            'size_bytes' => $this->sizeBytes,
            'checksum' => $this->checksum,
            'event_id' => $this->eventId,
        ];
    }
}
