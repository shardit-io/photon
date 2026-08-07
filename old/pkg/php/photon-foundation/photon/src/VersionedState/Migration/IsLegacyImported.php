<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Migration;

use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;

/**
 * Marker for synthetic history imported from a pre-Photon source.
 *
 * Legacy-import events reuse the shared aggregate-version bypass contract and
 * are hydrated without consulting the upcaster registry.
 */
interface IsLegacyImported extends DoesNotIncrementAggregateVersion {}
