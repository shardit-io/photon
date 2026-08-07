<?php

declare(strict_types=1);

namespace Init\Photon\Filament\FileUpload;

use Filament\Forms\Components\FileUpload;
use Illuminate\Validation\ValidationException;
use Init\Photon\Filament\Support\ActorFromAuth;
use Init\Photon\VersionedState\Files\BlobReferenceCodec;
use Init\Photon\VersionedState\Files\BlobStorage;
use Init\Photon\VersionedState\Files\PermanentBlobReference;
use Init\Photon\VersionedState\Files\StagedBlobReference;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class StagingFileUpload extends FileUpload
{
    protected ?string $photonContext = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fetchFileInformation(false);

        $this->afterStateHydrated(function (StagingFileUpload $component): void {
            $component->normalizeHydratedState();
        });

        $this->saveUploadedFileUsing(function (StagingFileUpload $component, TemporaryUploadedFile $file): ?string {
            try {
                $reference = $component->blobStorage()->stageUpload(
                    file: $file,
                    context: $component->photonContext,
                    uploadedBy: ActorFromAuth::resolve(),
                );
            } catch (\Throwable $e) {
                throw ValidationException::withMessages([
                    ($component->getStatePath(false) ?? 'file') => 'Upload failed before command submission: '.$e->getMessage(),
                ]);
            }

            return BlobReferenceCodec::encode($reference);
        });

        $this->getUploadedFileUsing(function (StagingFileUpload $component, mixed $file): ?array {
            $decoded = $component->decodeReference($file);

            if ($decoded instanceof StagedBlobReference) {
                return [
                    'name' => $decoded->originalFilename,
                    'size' => $decoded->sizeBytes ?? 0,
                    'type' => $decoded->contentType,
                    'url' => $component->blobStorage()->stagedUrl($decoded),
                ];
            }

            if ($decoded instanceof PermanentBlobReference) {
                return [
                    'name' => $decoded->originalFilename,
                    'size' => $decoded->sizeBytes ?? 0,
                    'type' => $decoded->contentType,
                    'url' => $component->blobStorage()->publicUrl($decoded),
                ];
            }

            return null;
        });

        $this->deleteUploadedFileUsing(function (StagingFileUpload $component, mixed $file): void {
            $decoded = $component->decodeReference($file);

            if ($decoded instanceof StagedBlobReference) {
                $component->blobStorage()->deleteStagedBlob($decoded);
            }
        });

        $this->dehydrateStateUsing(function (mixed $state) {
            return $this->decodeState($state);
        });
    }

    public function photonContext(string $context): static
    {
        $this->photonContext = $context;

        return $this;
    }

    public function normalizeHydratedState(): void
    {
        $this->rawState($this->encodeState($this->getRawState()));
    }

    protected function blobStorage(): BlobStorage
    {
        /** @var BlobStorage $storage */
        $storage = app(BlobStorage::class);

        return $storage;
    }

    protected function decodeReference(mixed $value): StagedBlobReference|PermanentBlobReference|null
    {
        return BlobReferenceCodec::tryDecode($value);
    }

    protected function encodeState(mixed $state): mixed
    {
        if (is_array($state)) {
            $encoded = [];

            foreach ($state as $key => $value) {
                $encoded[$key] = $this->encodeState($value);
            }

            return $encoded;
        }

        $decoded = $this->decodeReference($state);

        if ($decoded instanceof StagedBlobReference || $decoded instanceof PermanentBlobReference) {
            return BlobReferenceCodec::encode($decoded);
        }

        if (is_string($state) && trim($state) !== '') {
            return BlobReferenceCodec::encode(PermanentBlobReference::fromStoredKey($state));
        }

        return $state;
    }

    protected function decodeState(mixed $state): mixed
    {
        if (is_array($state)) {
            $decoded = [];

            foreach ($state as $key => $value) {
                $decoded[$key] = $this->decodeState($value);
            }

            return $decoded;
        }

        return $this->decodeReference($state) ?? $state;
    }
}
