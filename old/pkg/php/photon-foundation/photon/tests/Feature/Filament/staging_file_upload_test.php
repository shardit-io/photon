<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;
use Init\Photon\Filament\FileUpload\StagingFileUpload;
use Init\Photon\VersionedState\Files\BlobReferenceCodec;
use Init\Photon\VersionedState\Files\BlobStorage;
use Init\Photon\VersionedState\Files\PermanentBlobReference;
use Init\Photon\VersionedState\Files\StagedBlobReference;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

final class StagingFileUploadProbe extends StagingFileUpload
{
    public function encodeProbe(mixed $state): mixed
    {
        return $this->encodeState($state);
    }

    public function decodeProbe(mixed $state): mixed
    {
        return $this->decodeState($state);
    }

    public function saveUploadedFileProbe(TemporaryUploadedFile $file): mixed
    {
        $property = new ReflectionProperty($this, 'saveUploadedFileUsing');
        $property->setAccessible(true);
        $callback = $property->getValue($this);

        return $callback($this, $file);
    }
}

beforeEach(function (): void {
    Config::set('filesystems.disks.tmp-for-tests', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/tmp-for-tests'),
    ]);
    Config::set('livewire.temporary_file_upload.disk', 'tmp-for-tests');
});

function fakeUploadedPng(string $name): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'photon-staging-');

    if ($path === false) {
        throw new RuntimeException('Failed to allocate a temporary upload fixture.');
    }

    file_put_contents($path, 'png-fixture');

    return new UploadedFile($path, $name, 'image/png', null, true);
}

it('encodes existing permanent keys for Filament raw state and decodes them back to typed references', function (): void {
    $field = StagingFileUploadProbe::make('hero_image');

    $encoded = $field->encodeProbe('permanent/publication/pub-1/1/hero.png');
    $decoded = $field->decodeProbe($encoded);

    expect($encoded)->toBeString()
        ->and($decoded)->toBeInstanceOf(PermanentBlobReference::class)
        ->and($decoded->key)->toBe('permanent/publication/pub-1/1/hero.png');
});

it('round trips staged blob references through the opaque encoded field state', function (): void {
    $field = StagingFileUploadProbe::make('hero_image');
    $reference = new StagedBlobReference(
        stagingKey: 'staging/publication/upload.png',
        originalFilename: 'upload.png',
        contentType: 'image/png',
        sizeBytes: 123,
        checksum: 'abc',
    );
    $encoded = BlobReferenceCodec::encode($reference);
    $decoded = $field->decodeProbe($encoded);

    expect($decoded)->toBeInstanceOf(StagedBlobReference::class)
        ->and($decoded->stagingKey)->toBe('staging/publication/upload.png');
});

it('surfaces staging failures as field validation errors before any command dispatch', function (): void {
    app()->instance(BlobStorage::class, new class implements BlobStorage
    {
        public function stageUpload(TemporaryUploadedFile $file, ?string $context = null, ?string $uploadedBy = null): StagedBlobReference
        {
            throw new RuntimeException('staging backend offline');
        }

        public function finalizeStagedBlob(StagedBlobReference $reference, string $aggregateType, string $aggregateId, int $aggregateVersion, string $field, string $eventId, ?string $targetKey = null): PermanentBlobReference
        {
            throw new RuntimeException('not used');
        }

        public function deleteStagedBlob(StagedBlobReference|string $reference): void {}

        public function stagedUrl(StagedBlobReference $reference): string
        {
            return 'https://example.test/staged';
        }

        public function publicUrl(PermanentBlobReference|string $reference): string
        {
            return 'https://example.test/permanent';
        }
    });

    $field = StagingFileUploadProbe::make('hero_image')->photonContext('photon');
    $uploaded = fakeUploadedPng('hero.png');
    $temporary = TemporaryUploadedFile::createFromLivewire($uploaded->getRealPath());

    expect(fn () => $field->saveUploadedFileProbe($temporary))
        ->toThrow(ValidationException::class, 'Upload failed before command submission: staging backend offline');
});
