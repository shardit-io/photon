<?php

declare(strict_types=1);

namespace Tests\Fixtures\PhpStan\NoExternalCallWithoutReplayCheck;

use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class GoodPhotonActivity extends PhotonActivity
{
    public function charge(string $orderId): void
    {
        AssertNoSideEffectsDuringReplay::assert('charge');

        ExternalGateway::charge($orderId);
    }
}

final class ExternalGateway
{
    public static function charge(string $orderId): void {}
}
