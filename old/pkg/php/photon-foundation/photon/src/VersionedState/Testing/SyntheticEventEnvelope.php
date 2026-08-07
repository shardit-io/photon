<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use DateTimeImmutable;
use Init\Photon\VersionedState\Event;

/**
 * Per-event channel emitted by {@see SyntheticEventStream::envelopes()} for
 * test assertions about effective_at / recorded_at / aggregate_version
 * without polluting EventMetadata (those fields live on AppendContext / the
 * photon_events row, not on the metadata jsonb — see ADR-0007).
 */
final class SyntheticEventEnvelope
{
    public function __construct(
        public readonly Event $event,
        public readonly DateTimeImmutable $effectiveAt,
        public readonly DateTimeImmutable $recordedAt,
        public readonly int $version,
    ) {}
}
