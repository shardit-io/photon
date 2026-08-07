<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas\Activities;

use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class ReleaseOrderStockActivity extends PhotonActivity
{
    public function release(SagaStart $start, string $reason): void
    {
        AssertNoSideEffectsDuringReplay::assert('Order stock release must not run during replay.');

        if (! class_exists(\Init\Commerce\Stock\Actions\ReleaseStockForOrder::class)) {
            throw new \RuntimeException('ReleaseStockForOrder is unavailable.');
        }

        app(\Init\Commerce\Stock\Actions\ReleaseStockForOrder::class)->execute(
            $start->aggregateId(),
            meta: ['reason' => $reason, 'source' => 'payment-saga'],
        );
    }
}
