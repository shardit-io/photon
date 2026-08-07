<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures;

use Init\Photon\VersionedState\Temporal\PhotonActivity;

final class BadReplayGuardActivity extends PhotonActivity
{
    public function charge(): void
    {
        logger()->info('charge');
    }

    public function notify(): void
    {
        app('mailer')->raw('unsafe', static function (): void {});
    }
}
