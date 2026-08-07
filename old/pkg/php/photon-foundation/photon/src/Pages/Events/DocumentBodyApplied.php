<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Events;

use Init\Photon\Pages\Crdt\DocumentBodySnapshotDescriptor;
use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\ValidatesHydratedState;
use ReflectionProperty;

final class DocumentBodyApplied extends Event implements DoesNotIncrementAggregateVersion, ValidatesHydratedState
{
    private const INLINE_PREFIX = 'inline://';

    public function __construct(
        public readonly string $snapshot_url,
        public readonly int $size_bytes,
        public readonly string $checksum,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        self::assertPersistedSnapshotUrl($snapshot_url);

        parent::__construct($eventId, $metadata);
    }

    public static function forLocale(
        string $locale,
        string $snapshotUrl,
        int $sizeBytes,
        string $checksum,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ): self {
        $metadata ??= new EventMetadata;
        $normalizedLocale = trim(strtolower($locale));

        return new self(
            snapshot_url: $snapshotUrl,
            size_bytes: $sizeBytes,
            checksum: $checksum,
            eventId: $eventId,
            metadata: $metadata->withBodyLocale($normalizedLocale === '' ? 'en' : $normalizedLocale),
        );
    }

    public static function schemaVersion(): int
    {
        return 2;
    }

    public function locale(): string
    {
        $locale = trim(strtolower((string) ($this->metadata->bodyLocale ?? 'en')));

        return $locale === '' ? 'en' : $locale;
    }

    public function descriptor(): DocumentBodySnapshotDescriptor
    {
        return new DocumentBodySnapshotDescriptor(
            snapshotUrl: $this->snapshot_url,
            sizeBytes: $this->size_bytes,
            checksum: $this->checksum,
            eventId: $this->eventId,
        );
    }

    private static function assertPersistedSnapshotUrl(string $snapshotUrl): void
    {
        if (str_starts_with($snapshotUrl, self::INLINE_PREFIX)) {
            throw new \RuntimeException(self::remediationMessage());
        }
    }

    public function assertHydratedState(): void
    {
        if (
            ! $this->propertyIsInitialized('snapshot_url')
            || ! $this->propertyIsInitialized('size_bytes')
            || ! $this->propertyIsInitialized('checksum')
        ) {
            throw new \RuntimeException(self::remediationMessage());
        }

        self::assertPersistedSnapshotUrl($this->snapshot_url);
    }

    private static function remediationMessage(): string
    {
        return 'DocumentBodyApplied runtime descriptors must reference persisted blobs. '
            .'Use photon:document-body:backfill-blob-references for legacy inline history.';
    }

    private function propertyIsInitialized(string $property): bool
    {
        return new ReflectionProperty($this, $property)->isInitialized($this);
    }
}
