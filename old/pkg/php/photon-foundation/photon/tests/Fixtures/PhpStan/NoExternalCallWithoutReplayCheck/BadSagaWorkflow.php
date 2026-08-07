<?php

declare(strict_types=1);

namespace Tests\Fixtures\PhpStan\NoExternalCallWithoutReplayCheck;

use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;

final class BadSagaWorkflow extends Saga
{
    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): void
    {
        $this->ship($start);
    }

    private function ship(SagaStart $start): void
    {
        $start->activityKey('ship');
    }
}
