<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Illuminate\Support\Str;

/**
 * Immutable event base. Subclasses declare their payload as readonly
 * properties; mutation attempts become PHP fatals.
 *
 * Subclasses MUST call parent::__construct(metadata: $metadata) and
 * implement schemaVersion() returning a monotonically increasing int.
 */
abstract class Event
{
    public readonly string $eventId;

    public readonly EventMetadata $metadata;

    private static ?EventMetadata $pendingMetadata = null;

    public function __construct(?string $eventId = null, ?EventMetadata $metadata = null)
    {
        $this->eventId = $eventId ?? (string) Str::uuid7();
        $this->metadata = $metadata ?? new EventMetadata;
    }

    /**
     * Schema version stamped on the persisted envelope and consulted on read.
     * Bump when payload shape changes; the upcaster registry (slice #7) will
     * migrate older envelopes forward.
     */
    abstract public static function schemaVersion(): int;

    /**
     * Return a copy of this event with replaced metadata. Readonly props are
     * reinitialized inside __clone() — allowed since PHP 8.3.
     */
    public function withMetadata(EventMetadata $metadata): static
    {
        self::$pendingMetadata = $metadata;

        try {
            return clone $this;
        } finally {
            self::$pendingMetadata = null;
        }
    }

    public function __clone(): void
    {
        if (self::$pendingMetadata !== null) {
            /** @phpstan-ignore property.readOnlyAssignNotInConstructor */
            $this->metadata = self::$pendingMetadata;
        }
    }
}
