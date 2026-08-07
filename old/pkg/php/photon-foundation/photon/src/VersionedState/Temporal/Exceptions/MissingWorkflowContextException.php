<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal\Exceptions;

use RuntimeException;

/**
 * Thrown when a Temporal entrypoint is invoked without a WorkflowContext —
 * either WorkflowClient::start() received a null/invalid context, or a
 * PhotonActivity helper resolved WorkflowContext::current() and got null.
 */
final class MissingWorkflowContextException extends RuntimeException
{
    public static function forWorkflowClass(string $workflowClass): self
    {
        return new self(sprintf(
            'WorkflowClient::start(%s, ...) refused: WorkflowContext is mandatory '
            .'(correlation_id, command_id, parent_event_id, actor) and was not provided.',
            $workflowClass,
        ));
    }

    public static function forActivityDispatch(string $activityClass): self
    {
        return new self(sprintf(
            'PhotonActivity %s attempted to dispatch a command/event with no '
            .'active WorkflowContext::current() — activities must run inside a '
            .'WorkflowContext::scope() seeded by the worker.',
            $activityClass,
        ));
    }
}
