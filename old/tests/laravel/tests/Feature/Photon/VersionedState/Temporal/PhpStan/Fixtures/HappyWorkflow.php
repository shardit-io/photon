<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures;

use Init\Photon\VersionedState\Temporal\PhotonWorkflow;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class HappyWorkflow extends PhotonWorkflow
{
    #[WorkflowMethod]
    public function execute(WorkflowContext $ctx, string $payload): string
    {
        return $payload;
    }
}
