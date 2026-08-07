<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Marker for commands that target a specific aggregate. CommandBus performs
 * the optimistic-concurrency pre-flight check only for commands implementing
 * this interface AND exposing a non-null expectedAggregateVersion.
 */
interface AggregateScopedCommand
{
    public function aggregateType(): string;

    public function aggregateId(): string;
}
