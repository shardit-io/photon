<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan;

use Init\Photon\PhpStan\Rules\WorkflowEntrypointContextRule;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * Executable PHPStan-side coverage for WorkflowEntrypointContextRule. Runs
 * the rule in PHPStan's analyser harness against two fixtures and asserts
 * the error fires only on the bad one.
 *
 * @extends RuleTestCase<WorkflowEntrypointContextRule>
 */
final class WorkflowEntrypointContextRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new WorkflowEntrypointContextRule;
    }

    public function testHappyWorkflowProducesNoError(): void
    {
        $this->analyse(
            [__DIR__ . '/Fixtures/HappyWorkflow.php', __DIR__ . '/Fixtures/WorkflowMethod.php'],
            [],
        );
    }

    public function testMissingContextWorkflowRaisesError(): void
    {
        $this->analyse(
            [__DIR__ . '/Fixtures/MissingContextWorkflow.php', __DIR__ . '/Fixtures/WorkflowMethod.php'],
            [
                [
                    sprintf(
                        'PhotonWorkflow entrypoint %s::execute() first parameter must be %s, got string.',
                        \Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures\MissingContextWorkflow::class,
                        WorkflowContext::class,
                    ),
                    11,
                ],
            ],
        );
    }
}
