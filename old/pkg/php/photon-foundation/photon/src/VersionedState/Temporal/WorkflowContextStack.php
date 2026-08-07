<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal;

use Init\Photon\VersionedState\CausationContext;
use LogicException;

/**
 * Internal: process-wide stack of active WorkflowContext frames + the
 * CausationContext instance pinned to each frame.
 *
 * Lives in a separate class because WorkflowContext is `final readonly` and
 * PHP forbids default values on properties of readonly classes — even
 * static ones. Callers MUST go through WorkflowContext::scope() — push/pop
 * are public only because PHP has no friend-class visibility, and they are
 * marked @internal so static analysis flags any out-of-band usage.
 *
 * Long-lived workers (Roadrunner) should call assertEmpty() between
 * workflow/activity invocations to fail loudly on a leaked frame instead of
 * silently bleeding correlation_id from one workflow into the next.
 *
 * @internal Public only because PHP lacks package-private visibility. Use
 *           WorkflowContext::scope() to enter a workflow context.
 */
final class WorkflowContextStack
{
    /** @var list<array{ctx: WorkflowContext, causation: CausationContext}> */
    private static array $stack = [];

    /**
     * @return list<WorkflowContext>
     */
    public static function stack(): array
    {
        return array_map(static fn (array $frame): WorkflowContext => $frame['ctx'], self::$stack);
    }

    public static function currentCausation(): ?CausationContext
    {
        if (self::$stack === []) {
            return null;
        }

        return self::$stack[array_key_last(self::$stack)]['causation'];
    }

    /**
     * @internal Use WorkflowContext::scope() instead.
     */
    public static function push(WorkflowContext $ctx, CausationContext $causation): void
    {
        self::$stack[] = ['ctx' => $ctx, 'causation' => $causation];
    }

    /**
     * @internal Use WorkflowContext::scope() instead.
     */
    public static function pop(): void
    {
        array_pop(self::$stack);
    }

    /**
     * Roadrunner / Temporal worker hook: call between workflow or activity
     * invocations to verify no frame leaked from the previous run. Throws a
     * LogicException listing the leaked correlation_id when the stack is
     * non-empty so the worker can crash loudly instead of silently bleeding
     * triad state into the next request.
     */
    public static function assertEmpty(): void
    {
        if (self::$stack === []) {
            return;
        }

        $leaked = array_map(
            static fn (array $frame): string => $frame['ctx']->correlationId,
            self::$stack,
        );

        // Reset before throwing so the next worker iteration starts clean.
        self::$stack = [];

        throw new LogicException(sprintf(
            'WorkflowContextStack leaked %d frame(s) [%s] — every workflow / '
            .'activity invocation must enter via WorkflowContext::scope() so '
            .'frames are popped by the closure-form try/finally.',
            count($leaked),
            implode(', ', $leaked),
        ));
    }
}
