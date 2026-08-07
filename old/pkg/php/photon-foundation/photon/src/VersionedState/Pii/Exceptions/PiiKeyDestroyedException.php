<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Pii\Exceptions;

use RuntimeException;

final class PiiKeyDestroyedException extends RuntimeException
{
    public static function for(string $subject): self
    {
        return new self(sprintf(
            'PII key for subject "%s" has been crypto-shredded; '.
            'the key cannot be recreated and ciphertext bound to it is unrecoverable.',
            $subject,
        ));
    }
}
