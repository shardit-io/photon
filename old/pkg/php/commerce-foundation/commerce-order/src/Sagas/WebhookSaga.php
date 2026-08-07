<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas;

use Generator;
use Init\Commerce\Order\Sagas\Activities\DeliverWebhookActivity;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaLifecycleStore;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;

final class WebhookSaga extends Saga
{
    public function __construct(
        private readonly ReplayContext $replay,
        private readonly SagaLifecycleStore $lifecycle,
        private readonly DeliverWebhookActivity $deliverWebhook,
    ) {}

    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): Generator
    {
        if ($this->replay->isReplaying()) {
            return;
        }

        $retryCount = 0;
        $maxAttempts = max(1, (int) config('commerce.sagas.webhooks.max_attempts', 3));
        $urls = OrderSagaPayload::fromSagaStart($start)->webhookUrlsOrDefault();

        foreach ($urls as $url) {
            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                try {
                    $this->deliverWebhook->deliver($start, $url);

                    continue 2;
                } catch (\Throwable $exception) {
                    $message = trim($exception->getMessage()) !== ''
                        ? trim($exception->getMessage())
                        : 'Webhook delivery failed.';

                    if ($attempt < $maxAttempts) {
                        $retryCount++;
                        $this->lifecycle->markRetrying($start->eventId(), self::class, $retryCount, $message);

                        continue;
                    }

                    $this->deliverWebhook->recordDeadLetter($start, $url, $message, $retryCount);
                    $this->lifecycle->markDeadLettered($start->eventId(), self::class, $retryCount, $message);

                    if (false) {
                        yield null;
                    }

                    return;
                }
            }
        }

        $this->lifecycle->markCompleted($start->eventId(), self::class, $retryCount);

        if (false) {
            yield null;
        }
    }
}
