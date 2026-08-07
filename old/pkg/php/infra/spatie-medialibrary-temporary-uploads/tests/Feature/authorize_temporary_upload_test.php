<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Init\Spatie\MediaLibrary\TemporaryUploads\Contracts\TemporaryUploadAuthorizer;
use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;

class DenyPhotonTemporaryUploadAuthorizer implements TemporaryUploadAuthorizer
{
    public function canStore(Request $request, ?string $context, array $metadata): bool
    {
        return $context !== 'photon';
    }
}

it('supports a custom authorizer for temporary upload contexts', function () {
    Storage::fake('public');

    config()->set(
        'spatie-medialibrary-temporary-uploads.authorizer',
        DenyPhotonTemporaryUploadAuthorizer::class,
    );
    app()->forgetInstance(TemporaryUploadAuthorizer::class);

    $this->postJson('/api/temporary-uploads/v1/uploads', [
        'file' => fakePngUpload('blocked-builder-upload.png'),
        'context' => 'photon',
    ])
        ->assertForbidden()
        ->assertJsonPath('message', 'You are not allowed to upload Photon media.');

    expect(TemporaryUpload::query()->count())->toBe(0);
});

if (! function_exists('fakePngUpload')) {
    function fakePngUpload(string $name): \Illuminate\Http\UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'photon-media-');

        if ($path === false) {
            throw new RuntimeException('Failed to allocate temporary file.');
        }

        file_put_contents(
            $path,
            base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9WnSUs0AAAAASUVORK5CYII=',
                true,
            ) ?: '',
        );

        return new \Illuminate\Http\UploadedFile(
            $path,
            $name,
            'image/png',
            null,
            true,
        );
    }
}
