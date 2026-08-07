<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Marker for aggregates whose writes must never use optimistic concurrency.
 */
interface NoConcurrencyControl {}
