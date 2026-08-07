<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Commands;

use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\DefersExpectedVersionCheck;
use Init\Photon\VersionedState\Releases\Events\AggregateRemovedFromRelease;

/**
 * A2 remove-from-release — detach an aggregate from a draft/scheduled release.
 *
 * Generic / aggregate-agnostic: it rides the TARGET aggregate's release-scoped
 * stream (aggregateType/aggregateId = the aggregate being removed), so one command
 * + handler serves Document, Profile, Publication, Product, etc. The handler appends
 * an {@see AggregateRemovedFromRelease}
 * tombstone; the publisher then excludes the aggregate and the projector clears its
 * preview. Re-adding (a later staged event) out-orders the tombstone.
 */
final class RemoveAggregateFromRelease extends Command implements AggregateScopedCommand, DefersExpectedVersionCheck
{
    public function __construct(
        public readonly string $releaseId,
        public readonly string $targetAggregateType,
        public readonly string $targetAggregateId,
        int $expectedAggregateVersion = 0,
    ) {
        parent::__construct($expectedAggregateVersion);
    }

    public function aggregateType(): string
    {
        return $this->targetAggregateType;
    }

    public function aggregateId(): string
    {
        return $this->targetAggregateId;
    }
}
