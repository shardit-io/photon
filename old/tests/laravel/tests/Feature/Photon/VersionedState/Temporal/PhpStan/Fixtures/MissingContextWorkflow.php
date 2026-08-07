<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures;

use Init\Photon\VersionedState\Temporal\PhotonWorkflow;

final class MissingContextWorkflow extends PhotonWorkflow
{
    #[WorkflowMethod]
    public function execute(string $payload): string
    {
        return $payload;
    }
}
