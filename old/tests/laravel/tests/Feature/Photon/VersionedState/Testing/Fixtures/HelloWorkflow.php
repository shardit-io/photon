<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Testing\Fixtures;

use Init\Photon\VersionedState\Temporal\PhotonWorkflow;

/**
 * Plain greeting workflow used by {@see \Tests\Feature\Photon\VersionedState\Testing\WorkflowTestCaseTest}.
 *
 * The entrypoint is invoked through a closure passed to runWorkflow(), so the
 * SDK-specific #[WorkflowMethod] attribute is intentionally omitted —
 * exercising the framework path that does NOT require the Temporal SDK.
 */
final class HelloWorkflow extends PhotonWorkflow
{
    public function run(string $name): string
    {
        return 'hello '.$name;
    }
}
