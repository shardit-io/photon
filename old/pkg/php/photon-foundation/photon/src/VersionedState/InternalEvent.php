<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Marker for system-emitted events (saga health checks, scheduled probes, …).
 * Inherits the aggregate-version bypass via DoesNotIncrementAggregateVersion.
 */
interface InternalEvent extends DoesNotIncrementAggregateVersion {}
