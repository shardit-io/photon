<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Init\Photon\VersionedState\Files\PermanentBlobReference;
use Init\Photon\VersionedState\Files\Storage\LocalBlobStorage;
use Init\Photon\VersionedState\Files\Storage\S3BlobStorage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

it('stages finalizes and cleans up blobs on the local driver', function (): void {
    Storage::fake('blob-staging');
    Storage::fake('blob-permanent');

    Config::set('filesystems.disks.blob-staging', ['driver' => 'local', 'root' => storage_path('framework/testing/disks/blob-staging')]);
    Config::set('filesystems.disks.blob-permanent', ['driver' => 'local', 'root' => storage_path('framework/testing/disks/blob-permanent')]);
    Config::set('filesystems.disks.tmp-for-tests', ['driver' => 'local', 'root' => storage_path('framework/testing/disks/tmp-for-tests')]);
    Config::set('livewire.temporary_file_upload.disk', 'tmp-for-tests');

    $storage = new LocalBlobStorage([
        'staging_disk' => 'blob-staging',
        'permanent_disk' => 'blob-permanent',
        'staging_prefix' => 'staging',
        'permanent_prefix' => 'permanent',
    ]);

    $fixturePath = tempnam(sys_get_temp_dir(), 'photon-blob-');

    if ($fixturePath === false) {
        throw new RuntimeException('Failed to allocate a blob upload fixture.');
    }

    file_put_contents($fixturePath, 'blob-fixture');

    $uploaded = Mockery::mock(TemporaryUploadedFile::class);
    $uploaded->shouldReceive('storeAs')
        ->once()
        ->withArgs(function (string $directory, string $filename, string $disk): bool {
            Storage::disk($disk)->put($directory.'/'.$filename, 'blob-fixture');

            return true;
        })
        ->andReturnUsing(fn (string $directory, string $filename): string => $directory.'/'.$filename);
    $uploaded->shouldReceive('getClientOriginalName')->andReturn('hero image.png');
    $uploaded->shouldReceive('getMimeType')->andReturn('image/png');
    $uploaded->shouldReceive('getSize')->andReturn(strlen('blob-fixture'));
    $uploaded->shouldReceive('getRealPath')->andReturn($fixturePath);

    $staged = $storage->stageUpload($uploaded, 'publication', 'User:1|Tester');

    Storage::disk('blob-staging')->assertExists($staged->stagingKey);

    $permanent = $storage->finalizeStagedBlob($staged, 'publication', 'pub-1', 3, 'hero_image', 'evt-1');

    expect($permanent->key)->toContain('permanent/publication/pub-1/3/hero_image/evt-1-hero-image.png');
    Storage::disk('blob-permanent')->assertExists($permanent->key);
    Storage::disk('blob-staging')->assertMissing($staged->stagingKey);
});

it('derives public urls through the configured cdn base url', function (): void {
    $storage = new S3BlobStorage([
        'staging_disk' => 's3',
        'permanent_disk' => 's3',
        'permanent_prefix' => 'permanent',
        'cdn_base_url' => 'https://cdn.example.test/assets',
    ]);

    $url = $storage->publicUrl(PermanentBlobReference::fromStoredKey('permanent/publication/pub-1/1/hero.png'));

    expect($url)->toBe('https://cdn.example.test/assets/permanent/publication/pub-1/1/hero.png');
});

it('deletes staged blobs idempotently', function (): void {
    Storage::fake('blob-staging');

    $storage = new LocalBlobStorage([
        'staging_disk' => 'blob-staging',
        'permanent_disk' => 'blob-permanent',
        'staging_prefix' => 'staging',
        'permanent_prefix' => 'permanent',
    ]);

    $storage->deleteStagedBlob('staging/missing.txt');

    expect(true)->toBeTrue();
});
