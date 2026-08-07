<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas;

final readonly class PaymentChargeResult
{
    private function __construct(
        public bool $successful,
        public bool $retryable,
        public ?string $message = null,
        public ?string $chargeId = null,
    ) {}

    public static function succeeded(string $chargeId): self
    {
        return new self(
            successful: true,
            retryable: false,
            chargeId: trim($chargeId) !== '' ? trim($chargeId) : null,
        );
    }

    public static function retryableFailure(string $message): self
    {
        return new self(
            successful: false,
            retryable: true,
            message: trim($message) !== '' ? trim($message) : 'Payment charge failed.',
        );
    }

    public static function terminalFailure(string $message, ?string $chargeId = null): self
    {
        return new self(
            successful: false,
            retryable: false,
            message: trim($message) !== '' ? trim($message) : 'Payment charge failed.',
            chargeId: $chargeId !== null && trim($chargeId) !== '' ? trim($chargeId) : null,
        );
    }
}
