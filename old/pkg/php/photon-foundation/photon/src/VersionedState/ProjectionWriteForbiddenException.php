<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use RuntimeException;

/**
 * Thrown when a projection model write (save/delete/forceSave/forceDelete) is
 * attempted outside an active ProjectorContext::applying() scope.
 *
 * Sits at the flat VersionedState\ namespace (not under Exceptions\) by design
 * — slice acceptance criteria pin the literal FQCN.
 */
final class ProjectionWriteForbiddenException extends RuntimeException
{
    public static function forModel(string $model, string $operation): self
    {
        return new self(sprintf(
            'Projection model "%s" cannot %s outside an active projector context. '
            .'Projection state is owned by projectors; write through an event + projector '
            .'or wrap the call in ProjectorContext::applying().',
            $model,
            $operation,
        ));
    }
}
