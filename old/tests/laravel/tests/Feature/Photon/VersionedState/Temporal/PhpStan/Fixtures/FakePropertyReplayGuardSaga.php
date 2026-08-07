<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures;

use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class FakePropertyReplayGuardSaga extends Saga
{
    public function __construct(
        private readonly FakeReplayHelper $fakeReplay,
    ) {}

    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): void
    {
        if ($this->fakeReplay->isReplaying()) {
            return;
        }

        logger()->info('unsafe', [
            'aggregate' => $start->aggregateId(),
            'correlation' => $context->correlationId,
        ]);
    }
}

final class FakeReplayHelper
{
    public function isReplaying(): bool
    {
        return false;
    }
}
