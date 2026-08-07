<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures;

use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class GoodReplayGuardSaga extends Saga
{
    public function __construct(
        private readonly ReplayContext $replay,
    ) {}

    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): void
    {
        if ($this->replay->isReplaying()) {
            return;
        }

        logger()->info('safe', [
            'aggregate' => $start->aggregateId(),
            'event_class' => $start->event()::class,
            'correlation' => $context->correlationId,
        ]);
    }
}
