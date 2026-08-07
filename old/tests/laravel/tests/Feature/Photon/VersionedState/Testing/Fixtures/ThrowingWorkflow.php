<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Testing\Fixtures;

use Init\Photon\VersionedState\Temporal\PhotonWorkflow;
use RuntimeException;

/**
 * Workflow that always throws — used to verify that the WorkflowContext stack
 * is unwound by WorkflowContext::scope()'s finally block even on exception.
 */
final class ThrowingWorkflow extends PhotonWorkflow
{
    public function run(): never
    {
        throw new RuntimeException('intentional workflow failure');
    }
}
