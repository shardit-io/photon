<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures;

use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class BadReplayGuardSaga extends Saga
{
    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): void
    {
        logger()->info('unsafe', [
            'aggregate' => $start->aggregateId(),
            'correlation' => $context->correlationId,
        ]);
    }
}
