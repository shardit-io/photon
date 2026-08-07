<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal\Exceptions;

use RuntimeException;

final class WorkflowIdentityCollisionException extends RuntimeException
{
    public static function forWorkflowId(string $workflowId, string $expectedWorkflowClass, string $actualWorkflowClass): self
    {
        return new self(sprintf(
            'WorkflowClient::start(%s, ...) refused to treat workflowId %s as a successful launch because Temporal returned an existing execution for %s instead. '
            .'Direct workflow launches must use a distinct WorkflowContext commandId per logical workflow when they are not intended to deduplicate.',
            $expectedWorkflowClass,
            $workflowId,
            $actualWorkflowClass,
        ));
    }
}
