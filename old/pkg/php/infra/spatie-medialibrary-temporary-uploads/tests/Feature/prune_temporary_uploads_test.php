<?php

use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;

it('prunes expired temporary uploads', function () {
    $upload = $this->postJson('/api/temporary-uploads/v1/uploads', [
        'file' => fakePngUpload('expired-shot.png'),
        'context' => 'photon',
    ])->assertCreated()->json('upload');

    $record = TemporaryUpload::query()->where('uuid', $upload['id'])->firstOrFail();
    $record->update([
        'expires_at' => now()->subHour(),
    ]);

    $this->artisan('temporary-uploads:prune')
        ->expectsOutput('Pruned 1 expired temporary uploads.')
        ->assertSuccessful();

    expect(TemporaryUpload::query()->whereKey($record->getKey())->exists())->toBeFalse();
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
