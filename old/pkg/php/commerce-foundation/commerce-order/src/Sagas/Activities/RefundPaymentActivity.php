<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas\Activities;

use DateTimeImmutable;
use Init\Commerce\Order\Sagas\Events\PaymentRefunded;
use Init\Commerce\Order\Sagas\OrderSagaPayload;
use Init\Commerce\Order\Sagas\PaymentGateway;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class RefundPaymentActivity extends PhotonActivity
{
    public function __construct(
        private readonly PaymentGateway $gateway,
    ) {}

    public function refund(SagaStart $start, string $chargeId, string $reason): void
    {
        AssertNoSideEffectsDuringReplay::assert('Payment refund must not run during replay.');

        $payload = OrderSagaPayload::fromSagaStart($start);
        $refundId = $this->gateway->refund($payload, $chargeId, $reason);

        $this->recordEvent(
            new PaymentRefunded(
                chargeId: $chargeId,
                refundId: $refundId,
                reason: $reason,
                refundedAt: new DateTimeImmutable('now'),
            ),
            $start->aggregateType(),
            $start->aggregateId(),
        );
    }
}
