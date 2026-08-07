<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures;

/**
 * Stand-in for Temporal\Workflow\WorkflowMethod used by the PHPStan
 * rule fixtures. The package does not require temporal/sdk, so we declare
 * a local attribute with the same simple name; the rule matches by
 * "WorkflowMethod" suffix.
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class WorkflowMethod
{
}
