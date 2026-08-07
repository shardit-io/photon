<?php

use Illuminate\Support\Facades\Storage;
use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;

it('stores a temporary upload and returns a builder-friendly payload', function () {
    Storage::fake('public');

    $response = $this->postJson('/api/temporary-uploads/v1/uploads', [
        'file' => fakePngUpload('gallery-shot.png'),
        'context' => 'photon',
        'metadata' => [
            'block' => 'media-gallery',
        ],
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('upload.kind', 'temporary-upload')
        ->assertJsonPath('upload.context', 'photon')
        ->assertJsonPath('upload.width', 1)
        ->assertJsonPath('upload.height', 1);

    $temporaryUpload = TemporaryUpload::query()->first();

    expect($temporaryUpload)->not->toBeNull();
    expect($temporaryUpload?->getFirstMedia(config('spatie-medialibrary-temporary-uploads.collection')))->not->toBeNull();
    expect($response->json('upload.id'))->toBe($temporaryUpload?->uuid);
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
