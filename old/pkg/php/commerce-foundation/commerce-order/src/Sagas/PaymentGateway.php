<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas;

interface PaymentGateway
{
    public function charge(OrderSagaPayload $order): PaymentChargeResult;

    public function refund(OrderSagaPayload $order, string $chargeId, string $reason): string;
}
