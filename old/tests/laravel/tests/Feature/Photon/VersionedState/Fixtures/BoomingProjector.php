<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\Projector;
use RuntimeException;

/**
 * Fixture projector whose applyProfileCreated throws, used to exercise the
 * Projector::on outcome=error path (span attribute + PROJECTOR_LATENCY tag).
 */
final class BoomingProjector extends Projector
{
    public function applyProfileCreated(ProfileCreated $event): void
    {
        throw new RuntimeException('projector boom');
    }
}
