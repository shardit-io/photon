<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Sagas;

use Init\Photon\VersionedState\Temporal\PhotonWorkflow;

/**
 * Shared public base for Temporal-backed Photon sagas.
 *
 * Concrete sagas keep their own #[WorkflowMethod] entrypoint so the package
 * can enforce replay-safe shapes without forcing one fixed method name or
 * signature across every workflow.
 */
abstract class Saga extends PhotonWorkflow
{
    final protected function stepPlan(): SagaStepPlan
    {
        return new SagaStepPlan;
    }

    final protected function skipCompensation(\Throwable $reason): never
    {
        throw new SagaSkipCompensation($reason);
    }
}
