<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas\Activities;

use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class CancelOrderActivity extends PhotonActivity
{
    public function cancel(SagaStart $start, string $reason): void
    {
        AssertNoSideEffectsDuringReplay::assert('Order cancellation must not run during replay.');

        if (! class_exists(\Init\Commerce\Order\Actions\CancelOrder::class)) {
            throw new \RuntimeException('CancelOrder is unavailable.');
        }

        app(\Init\Commerce\Order\Actions\CancelOrder::class)->execute($start->aggregateId(), $reason);
    }
}
