<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas;

use Illuminate\Support\Facades\Http;

final class LaravelOrderWebhookSender implements OrderWebhookSender
{
    public function deliver(string $url, array $payload): int
    {
        $response = Http::timeout((int) config('commerce.sagas.webhooks.timeout_seconds', 5))
            ->acceptJson()
            ->asJson()
            ->post($url, $payload);

        $response->throw();

        return $response->status();
    }
}
