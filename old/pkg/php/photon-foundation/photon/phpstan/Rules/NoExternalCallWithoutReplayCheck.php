<?php

declare(strict_types=1);

namespace Init\Photon\PhpStan\Rules;

use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<ClassMethod>
 */
final class NoExternalCallWithoutReplayCheck implements Rule
{
    public function __construct(
        private readonly ReplaySafetyInspector $inspector = new ReplaySafetyInspector,
    ) {}

    public function getNodeType(): string
    {
        return ClassMethod::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $scope->isInClass()) {
            return [];
        }

        $class = $scope->getClassReflection();

        if ($class->isSubclassOf(Saga::class) && $this->hasWorkflowMethodAttribute($node)) {
            if ($this->inspector->hasSagaReplayGuard($node, $scope)) {
                return [];
            }

            return [
                RuleErrorBuilder::message(sprintf(
                    'Saga workflow %s::%s() must short-circuit on %s::isReplaying() before side effects.',
                    $class->getName(),
                    (string) $node->name,
                    ReplayContext::class,
                ))->identifier('photon.sagaReplayGuardMissing')->build(),
            ];
        }

        if (! $class->isSubclassOf(PhotonActivity::class) || ! $this->requiresActivityGuard($node)) {
            return [];
        }

        if ($this->inspector->hasActivityReplayAssertion($node)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'PhotonActivity %s::%s() must begin with %s::assert(...) before external calls.',
                $class->getName(),
                (string) $node->name,
                AssertNoSideEffectsDuringReplay::class,
            ))->identifier('photon.activityReplayAssertionMissing')->build(),
        ];
    }

    private function hasWorkflowMethodAttribute(ClassMethod $method): bool
    {
        foreach ($method->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                $name = $attribute->name->toString();
                if ($name === 'WorkflowMethod' || str_ends_with($name, '\\WorkflowMethod')) {
                    return true;
                }
            }
        }

        return false;
    }

    private function requiresActivityGuard(ClassMethod $method): bool
    {
        if (! $method->isPublic() || $method->isStatic() || $method->name->toString() === '__construct') {
            return false;
        }

        return true;
    }
}
