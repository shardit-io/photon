<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads\Exceptions;

use RuntimeException;

class TemporaryUploadNotFound extends RuntimeException
{
    public static function forUuid(string $uuid): self
    {
        return new self("Temporary upload [{$uuid}] was not found.");
    }
}
