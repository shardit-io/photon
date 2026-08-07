<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas;

use Init\Photon\VersionedState\Sagas\SagaStart;

final readonly class OrderSagaPayload
{
    /**
     * @param  array<string, mixed>  $customerSnapshot
     * @param  list<string>  $webhookUrls
     */
    public function __construct(
        public string $orderId,
        public string $orderNumber,
        public string $currency,
        public string $totalAmount,
        public array $customerSnapshot,
        public array $webhookUrls,
    ) {}

    public static function fromSagaStart(SagaStart $start): self
    {
        $event = $start->event();

        return new self(
            orderId: self::requireString($event, 'orderId'),
            orderNumber: self::requireString($event, 'orderNumber'),
            currency: self::requireString($event, 'currency'),
            totalAmount: self::requireString($event, 'totalAmount'),
            customerSnapshot: self::arrayValue($event, 'customerSnapshot'),
            webhookUrls: self::stringList($event, 'webhookUrls'),
        );
    }

    public function customerEmail(): ?string
    {
        $email = $this->customerSnapshot['email'] ?? null;

        return is_string($email) && trim($email) !== '' ? trim($email) : null;
    }

    /**
     * @return list<string>
     */
    public function webhookUrlsOrDefault(): array
    {
        if ($this->webhookUrls !== []) {
            return $this->webhookUrls;
        }

        $configured = config('commerce.sagas.webhooks.order_placed_urls', []);

        if (! is_array($configured)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn (mixed $value): string => is_string($value) ? trim($value) : '', $configured),
            static fn (string $value): bool => $value !== '',
        ));
    }

    private static function requireString(object $event, string $property): string
    {
        $value = $event->{$property} ?? null;

        if (! is_string($value) || trim($value) === '') {
            throw new \InvalidArgumentException(sprintf(
                'Saga start event [%s] is missing required property [%s].',
                $event::class,
                $property,
            ));
        }

        return trim($value);
    }

    /**
     * @return array<string, mixed>
     */
    private static function arrayValue(object $event, string $property): array
    {
        $value = $event->{$property} ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * @return list<string>
     */
    private static function stringList(object $event, string $property): array
    {
        $value = $event->{$property} ?? null;

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn (mixed $item): string => is_string($item) ? trim($item) : '', $value),
            static fn (string $item): bool => $item !== '',
        ));
    }
}
