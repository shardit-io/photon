<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas;

use Generator;
use Init\Commerce\Order\Sagas\Activities\SendEmailActivity;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaLifecycleStore;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;

final class EmailSaga extends Saga
{
    public function __construct(
        private readonly ReplayContext $replay,
        private readonly SagaLifecycleStore $lifecycle,
        private readonly SendEmailActivity $sendEmail,
    ) {}

    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): Generator
    {
        if ($this->replay->isReplaying()) {
            return;
        }

        $recipient = OrderSagaPayload::fromSagaStart($start)->customerEmail();

        if ($recipient !== null) {
            $this->sendEmail->send($start, $recipient);
        }

        $this->lifecycle->markCompleted($start->eventId(), self::class);

        if (false) {
            yield null;
        }
    }
}
