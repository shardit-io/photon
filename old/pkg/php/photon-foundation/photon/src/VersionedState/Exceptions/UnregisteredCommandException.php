<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Exceptions;

use RuntimeException;

final class UnregisteredCommandException extends RuntimeException
{
    public static function for(string $commandClass): self
    {
        return new self(sprintf(
            'No handler registered with CommandBus for command "%s".',
            $commandClass,
        ));
    }
}
