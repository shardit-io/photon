<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Pii\Exceptions;

use RuntimeException;
use Throwable;

final class PiiCiphertextCorruptedException extends RuntimeException
{
    public static function for(string $subject, ?Throwable $previous = null): self
    {
        return new self(
            sprintf(
                'PII ciphertext for subject "%s" failed authenticated decryption; '.
                'either the row was tampered with or the wrong key was used.',
                $subject,
            ),
            previous: $previous,
        );
    }
}
