<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas\Activities;

use DateTimeImmutable;
use Init\Commerce\Order\Sagas\Events\PaymentChargeFailed;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class RecordPaymentFailureActivity extends PhotonActivity
{
    public function record(SagaStart $start, string $message, int $retryCount): void
    {
        AssertNoSideEffectsDuringReplay::assert('Payment failure recording must not run during replay.');

        $this->recordEvent(
            new PaymentChargeFailed(
                message: $message,
                retryCount: $retryCount,
                failedAt: new DateTimeImmutable('now'),
            ),
            $start->aggregateType(),
            $start->aggregateId(),
        );
    }
}
