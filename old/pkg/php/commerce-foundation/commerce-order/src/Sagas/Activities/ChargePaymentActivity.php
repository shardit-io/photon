<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas\Activities;

use DateTimeImmutable;
use Init\Commerce\Order\Sagas\Events\PaymentCharged;
use Init\Commerce\Order\Sagas\OrderSagaPayload;
use Init\Commerce\Order\Sagas\PaymentChargeResult;
use Init\Commerce\Order\Sagas\PaymentGateway;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class ChargePaymentActivity extends PhotonActivity
{
    public function __construct(
        private readonly PaymentGateway $gateway,
    ) {}

    public function charge(SagaStart $start): PaymentChargeResult
    {
        AssertNoSideEffectsDuringReplay::assert('Payment charge must not run during replay.');

        $payload = OrderSagaPayload::fromSagaStart($start);
        $result = $this->gateway->charge($payload);

        if ($result->successful && $result->chargeId !== null) {
            $this->recordEvent(
                new PaymentCharged(
                    chargeId: $result->chargeId,
                    amount: $payload->totalAmount,
                    currency: $payload->currency,
                    chargedAt: new DateTimeImmutable('now'),
                ),
                $start->aggregateType(),
                $start->aggregateId(),
            );
        }

        return $result;
    }
}
