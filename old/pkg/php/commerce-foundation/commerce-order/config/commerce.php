<?php

return [
    'sagas' => [
        'payments' => [
            'max_attempts' => (int) env('COMMERCE_SAGA_PAYMENT_MAX_ATTEMPTS', 3),
        ],
        'webhooks' => [
            'max_attempts' => (int) env('COMMERCE_SAGA_WEBHOOK_MAX_ATTEMPTS', 3),
            'timeout_seconds' => (int) env('COMMERCE_SAGA_WEBHOOK_TIMEOUT_SECONDS', 5),
            'order_placed_urls' => array_values(array_filter(array_map(
                static fn (string $value): string => trim($value),
                explode(',', (string) env('COMMERCE_SAGA_ORDER_WEBHOOK_URLS', '')),
            ))),
        ],
    ],
];
