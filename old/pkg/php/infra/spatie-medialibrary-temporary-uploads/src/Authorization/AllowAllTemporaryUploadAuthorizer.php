<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads\Authorization;

use Illuminate\Http\Request;
use Init\Spatie\MediaLibrary\TemporaryUploads\Contracts\TemporaryUploadAuthorizer;

class AllowAllTemporaryUploadAuthorizer implements TemporaryUploadAuthorizer
{
    public function canStore(Request $request, ?string $context, array $metadata): bool
    {
        return true;
    }
}
