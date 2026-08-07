<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Files\PendingStagedFileUpload;
use Init\Photon\VersionedState\InternalEvent;

final class EntityCreationFailed extends Event implements InternalEvent
{
    /**
     * @param  list<array{field:string,reference:array<string,scalar|null>}>  $uploads
     */
    public function __construct(
        public readonly string $creationAttemptId,
        public readonly string $aggregateType,
        public readonly string $aggregateId,
        public readonly array $uploads,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct(
            eventId: $eventId ?? self::eventIdForAttempt($creationAttemptId),
            metadata: self::markInternal($metadata),
        );
    }

    public static function schemaVersion(): int
    {
        return 1;
    }

    /**
     * @param  list<PendingStagedFileUpload>  $uploads
     */
    public static function fromPendingUploads(
        string $creationAttemptId,
        string $aggregateType,
        string $aggregateId,
        array $uploads,
        ?EventMetadata $metadata = null,
    ): self {
        return new self(
            creationAttemptId: $creationAttemptId,
            aggregateType: $aggregateType,
            aggregateId: $aggregateId,
            uploads: array_map(
                static fn (PendingStagedFileUpload $upload): array => [
                    'field' => $upload->field,
                    'reference' => $upload->reference->toArray(),
                ],
                $uploads,
            ),
            metadata: $metadata,
        );
    }

    private static function eventIdForAttempt(string $creationAttemptId): string
    {
        $hash = sha1('entity-creation-failed|'.$creationAttemptId);
        $timeHiAndVersion = sprintf('%04x', (hexdec(substr($hash, 12, 4)) & 0x0fff) | 0x5000);
        $clockSeqAndVariant = sprintf('%04x', (hexdec(substr($hash, 16, 4)) & 0x3fff) | 0x8000);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            $timeHiAndVersion,
            $clockSeqAndVariant,
            substr($hash, 20, 12),
        );
    }

    private static function markInternal(?EventMetadata $metadata): EventMetadata
    {
        $metadata ??= new EventMetadata;

        if ($metadata->isInternal) {
            return $metadata;
        }

        return EventMetadata::fromArray(array_merge(
            $metadata->toArray(),
            ['is_internal' => true],
        ));
    }
}
