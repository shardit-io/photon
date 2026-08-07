<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas;

interface OrderWebhookSender
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function deliver(string $url, array $payload): int;
}
