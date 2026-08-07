<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads\Contracts;

use Illuminate\Http\Request;

interface TemporaryUploadAuthorizer
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function canStore(Request $request, ?string $context, array $metadata): bool;
}
