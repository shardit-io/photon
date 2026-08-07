<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

use RuntimeException;

final class MissingReadBarrierException extends RuntimeException
{
    public static function forSurface(string $surface): self
    {
        return new self(sprintf(
            'No read barrier is registered for surface [%s]. Register a surface-specific barrier before using ReadYourWritesGuard.',
            $surface,
        ));
    }
}
