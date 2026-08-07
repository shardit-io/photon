<?php

declare(strict_types=1);

namespace Init\Photon\PhpStan\Rules;

use Init\Photon\VersionedState\Temporal\PhotonWorkflow;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Error: every PhotonWorkflow subclass method tagged with #[WorkflowMethod]
 * (Temporal SDK's entrypoint marker) MUST declare WorkflowContext as its
 * FIRST parameter. Enforced as an error because correlation_id/command_id
 * propagation depends on it — a workflow that starts without the triad
 * silently breaks downstream cause-chain reconstruction.
 *
 * @implements Rule<ClassMethod>
 */
final class WorkflowEntrypointContextRule implements Rule
{
    public function getNodeType(): string
    {
        return ClassMethod::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $scope->isInClass()) {
            return [];
        }

        $classReflection = $scope->getClassReflection();
        if ($classReflection === null) {
            return [];
        }

        if (! $classReflection->isSubclassOf(PhotonWorkflow::class)) {
            return [];
        }

        if (! $this->hasWorkflowMethodAttribute($node)) {
            return [];
        }

        $params = $node->getParams();
        if ($params === []) {
            return [
                RuleErrorBuilder::message(sprintf(
                    'PhotonWorkflow entrypoint %s::%s() must declare %s as its first parameter.',
                    $classReflection->getName(),
                    (string) $node->name,
                    WorkflowContext::class,
                ))->identifier('photon.workflowContextMissing')->build(),
            ];
        }

        $first = $params[0];
        $type = $first->type;
        $typeName = $type instanceof Node\Name
            ? $type->toString()
            : ($type instanceof Node\Identifier ? $type->name : null);

        if ($typeName === null || ! $this->isWorkflowContext($typeName, $scope)) {
            return [
                RuleErrorBuilder::message(sprintf(
                    'PhotonWorkflow entrypoint %s::%s() first parameter must be %s, got %s.',
                    $classReflection->getName(),
                    (string) $node->name,
                    WorkflowContext::class,
                    $typeName ?? '(untyped)',
                ))->identifier('photon.workflowContextWrongType')->build(),
            ];
        }

        return [];
    }

    private function hasWorkflowMethodAttribute(ClassMethod $node): bool
    {
        foreach ($node->attrGroups as $group) {
            foreach ($group->attrs as $attr) {
                $name = $attr->name->toString();
                if ($name === 'WorkflowMethod' || str_ends_with($name, '\\WorkflowMethod')) {
                    return true;
                }
            }
        }

        return false;
    }

    private function isWorkflowContext(string $typeName, Scope $scope): bool
    {
        $resolved = ltrim($typeName, '\\');
        if ($resolved === ltrim(WorkflowContext::class, '\\')) {
            return true;
        }

        // Resolve via the file's namespace.
        $nsName = $scope->resolveName(new Node\Name($typeName));

        return ltrim($nsName, '\\') === ltrim(WorkflowContext::class, '\\');
    }
}
