<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures;

use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class GoodReplayGuardActivity extends PhotonActivity
{
    public function charge(): void
    {
        AssertNoSideEffectsDuringReplay::assert('payment charge');

        logger()->info('charge');
    }
}
