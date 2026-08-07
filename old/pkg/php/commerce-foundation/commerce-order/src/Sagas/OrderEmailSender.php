<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas;

interface OrderEmailSender
{
    public function send(OrderSagaPayload $order, string $to, string $subject, string $body): void;
}
