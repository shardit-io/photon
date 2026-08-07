<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas;

final class SimulatedPaymentGateway implements PaymentGateway
{
    public function charge(OrderSagaPayload $order): PaymentChargeResult
    {
        return PaymentChargeResult::succeeded('charge-'.$order->orderId);
    }

    public function refund(OrderSagaPayload $order, string $chargeId, string $reason): string
    {
        return 'refund-'.$chargeId;
    }
}
