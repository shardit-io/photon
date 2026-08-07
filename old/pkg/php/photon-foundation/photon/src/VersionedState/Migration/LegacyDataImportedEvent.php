<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Migration;

use Init\Photon\VersionedState\Event;

/**
 * Shared base for concrete <Aggregate>LegacyImported events.
 *
 * Concrete subclasses own the imported payload shape; this base only marks
 * the event as legacy-imported for runtime conventions.
 */
abstract class LegacyDataImportedEvent extends Event implements IsLegacyImported {}
