<?php

declare(strict_types=1);

namespace Tests\Fixtures\PhpStan\NoExternalCallWithoutReplayCheck;

use Init\Photon\VersionedState\Temporal\PhotonActivity;

final class BadPhotonActivity extends PhotonActivity
{
    public function charge(string $orderId): void
    {
        ExternalGateway::charge($orderId);
    }

    public function notify(string $orderId): void
    {
        $client = app(ExternalGatewayClient::class);
        $client->send($orderId);
    }
}

final class ExternalGateway
{
    public static function charge(string $orderId): void {}
}

final class ExternalGatewayClient
{
    public function send(string $orderId): void {}
}
