<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas\Activities;

use DateTimeImmutable;
use Init\Commerce\Order\Sagas\Events\EmailSent;
use Init\Commerce\Order\Sagas\OrderEmailSender;
use Init\Commerce\Order\Sagas\OrderSagaPayload;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class SendEmailActivity extends PhotonActivity
{
    public function __construct(
        private readonly OrderEmailSender $sender,
    ) {}

    public function send(SagaStart $start, string $recipient): void
    {
        AssertNoSideEffectsDuringReplay::assert('Order email send must not run during replay.');

        $payload = OrderSagaPayload::fromSagaStart($start);
        $subject = sprintf('Order %s received', $payload->orderNumber);
        $body = sprintf(
            'Order %s totaling %s %s has been received.',
            $payload->orderNumber,
            $payload->totalAmount,
            $payload->currency,
        );

        $this->sender->send($payload, $recipient, $subject, $body);

        $this->recordEvent(
            new EmailSent(
                recipient: $recipient,
                subject: $subject,
                sentAt: new DateTimeImmutable('now'),
            ),
            $start->aggregateType(),
            $start->aggregateId(),
        );
    }
}
