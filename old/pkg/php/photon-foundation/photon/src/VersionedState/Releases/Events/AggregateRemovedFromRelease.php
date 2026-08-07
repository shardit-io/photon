<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Events;

use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\IgnoredByAggregateReplay;
use Init\Photon\VersionedState\Releases\ReleaseAwareProjector;
use Init\Photon\VersionedState\Releases\ReleasePublisher;

/**
 * A2 — release-scoped REMOVAL tombstone (remove-from-release).
 *
 * Rides the TARGET aggregate's stream (aggregate_type/aggregate_id = the
 * aggregate being detached), appended release-scoped via AppendContext(releaseId:),
 * so it shares the release_id with the staged events AND the type+id with the
 * replay/preview path. It marks the aggregate as no longer part of the release:
 *
 *  - {@see ReleasePublisher::touchedAggregates}
 *    excludes any aggregate whose LATEST release-scoped event (by append_order) is
 *    this tombstone, so a once-staged aggregate stops publishing.
 *  - {@see ReleaseAwareProjector} clears that
 *    aggregate's preview projection (driver cleanup + release_contents /
 *    release_aggregate_versions delete).
 *
 * Re-adding after removal is free — a later staged event out-orders the tombstone
 * by append_order, so the aggregate is touched (and previewed) again. Generic /
 * aggregate-agnostic: removal needs no per-domain payload, only the cleanup the
 * existing per-domain ReleasePreviewDriver::cleanup already provides.
 */
final class AggregateRemovedFromRelease extends Event implements DoesNotIncrementAggregateVersion, IgnoredByAggregateReplay
{
    public function __construct(
        public readonly string $aggregateType,
        public readonly string $aggregateId,
        public readonly string $releaseId,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
