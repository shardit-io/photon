<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas\Activities;

use DateTimeImmutable;
use Init\Commerce\Order\Sagas\Events\WebhookDeadLettered;
use Init\Commerce\Order\Sagas\Events\WebhookDelivered;
use Init\Commerce\Order\Sagas\OrderSagaPayload;
use Init\Commerce\Order\Sagas\OrderWebhookSender;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class DeliverWebhookActivity extends PhotonActivity
{
    public function __construct(
        private readonly OrderWebhookSender $sender,
    ) {}

    public function deliver(SagaStart $start, string $url): void
    {
        AssertNoSideEffectsDuringReplay::assert('Order webhook delivery must not run during replay.');

        $payload = OrderSagaPayload::fromSagaStart($start);
        $statusCode = $this->sender->deliver($url, [
            'order_id' => $payload->orderId,
            'order_number' => $payload->orderNumber,
            'currency' => $payload->currency,
            'total_amount' => $payload->totalAmount,
        ]);

        $this->recordEvent(
            new WebhookDelivered(
                url: $url,
                statusCode: $statusCode,
                deliveredAt: new DateTimeImmutable('now'),
            ),
            $start->aggregateType(),
            $start->aggregateId(),
        );
    }

    public function recordDeadLetter(SagaStart $start, string $url, string $message, int $retryCount): void
    {
        AssertNoSideEffectsDuringReplay::assert('Webhook dead-letter recording must not run during replay.');

        $this->recordEvent(
            new WebhookDeadLettered(
                url: $url,
                message: $message,
                retryCount: $retryCount,
                deadLetteredAt: new DateTimeImmutable('now'),
            ),
            $start->aggregateType(),
            $start->aggregateId(),
        );
    }
}
