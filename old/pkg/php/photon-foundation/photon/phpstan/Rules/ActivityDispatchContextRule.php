<?php

declare(strict_types=1);

namespace Init\Photon\PhpStan\Rules;

use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Optional advisory for PhotonActivity subclasses that bypass the inherited
 * dispatch()/recordEvent() helpers and therefore skip workflow-scoped
 * correlation_id + command_id propagation.
 *
 * This rule is intentionally not part of the default package phpstan import.
 * Teams that want the advisory register it explicitly in their own
 * phpstan.neon after importing vendor/init/photon/phpstan.neon.
 *
 * The rule covers both direct CommandBus::dispatch() and EventStore::append()
 * calls so the EventStore escape path is no longer a silent carve-out.
 *
 * Out of scope (deliberately):
 *   - Calls through a custom dispatcher closure resolved from the container
 *     under PhotonActivity::CONTAINER_DISPATCHER_KEY — that dispatcher is
 *     itself the bridge tested at the dispatcher binding seam.
 *   - Calls outside PhotonActivity subclasses (workflow bodies, request
 *     handlers, console commands) — the rule's target is the activity
 *     boundary, not all framework code.
 *
 * @implements Rule<MethodCall>
 */
final class ActivityDispatchContextRule implements Rule
{
    private const TARGETS = [
        // class-FQCN => method name
        CommandBus::class => 'dispatch',
        EventStore::class => 'append',
    ];

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node->name instanceof Node\Identifier) {
            return [];
        }

        $methodName = (string) $node->name;
        if (! in_array($methodName, array_values(self::TARGETS), true)) {
            return [];
        }

        if (! $scope->isInClass()) {
            return [];
        }

        $classReflection = $scope->getClassReflection();
        if (! $classReflection->isSubclassOf(PhotonActivity::class)) {
            return [];
        }

        $callerType = $scope->getType($node->var);
        $callerClasses = $callerType->getObjectClassNames();
        if ($callerClasses === []) {
            return [];
        }

        foreach ($callerClasses as $callerClass) {
            $callerFqcn = ltrim($callerClass, '\\');
            foreach (self::TARGETS as $targetClass => $targetMethod) {
                if ($callerFqcn !== ltrim($targetClass, '\\')) {
                    continue;
                }
                if ($targetMethod !== $methodName) {
                    continue;
                }

                return [
                    RuleErrorBuilder::message(sprintf(
                        '%s::%s() calls %s::%s() directly without going through %s — '
                        .'use $this->%s(...) so correlation_id / command_id propagate.',
                        $classReflection->getName(),
                        $scope->getFunctionName() ?? '(closure)',
                        $targetClass,
                        $targetMethod,
                        WorkflowContext::class,
                        $targetMethod === 'append' ? 'recordEvent' : 'dispatch',
                    ))
                        ->identifier('photon.activityDispatchContext')
                        ->tip(sprintf(
                            'Replace direct %s::%s() with $this->%s(...) inside PhotonActivity subclasses.',
                            $targetClass,
                            $targetMethod,
                            $targetMethod === 'append' ? 'recordEvent' : 'dispatch',
                        ))
                        ->build(),
                ];
            }
        }

        return [];
    }
}
