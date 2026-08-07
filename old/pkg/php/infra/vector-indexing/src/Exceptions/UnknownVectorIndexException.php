<?php

namespace Init\VectorIndexing\Exceptions;

use InvalidArgumentException;

class UnknownVectorIndexException extends InvalidArgumentException
{
    public static function forKey(string $key): self
    {
        return new self(sprintf('Vector index [%s] is not registered.', $key));
    }
}
