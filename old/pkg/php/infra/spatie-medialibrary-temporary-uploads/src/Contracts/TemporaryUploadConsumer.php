<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads\Contracts;

use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

interface TemporaryUploadConsumer
{
    /**
     * @param array<string, mixed> $customProperties
     */
    public function consume(
        string $temporaryUploadUuid,
        HasMedia $target,
        string $collectionName,
        array $customProperties = [],
    ): Media;
}
