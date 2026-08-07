<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files\Storage;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Files\BlobStorage;
use Init\Photon\VersionedState\Files\PermanentBlobReference;
use Init\Photon\VersionedState\Files\StagedBlobReference;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

abstract class FilesystemBlobStorage implements BlobStorage
{
    /**
     * @param  array{
     *     staging_disk?: string,
     *     permanent_disk?: string,
     *     staging_prefix?: string,
     *     permanent_prefix?: string,
     *     cdn_base_url?: ?string
     * }  $config
     */
    public function __construct(
        protected readonly array $config,
    ) {}

    public function stageUpload(TemporaryUploadedFile $file, ?string $context = null, ?string $uploadedBy = null): StagedBlobReference
    {
        $path = $file->storeAs(
            $this->stagingDirectory($context),
            $this->stagingFilename($file->getClientOriginalName()),
            $this->stagingDisk(),
        );

        return new StagedBlobReference(
            stagingKey: $path,
            originalFilename: $file->getClientOriginalName(),
            contentType: $file->getMimeType(),
            sizeBytes: $file->getSize(),
            checksum: hash_file('sha256', $file->getRealPath()) ?: null,
            uploadedBy: $uploadedBy,
            context: $context,
        );
    }

    public function finalizeStagedBlob(
        StagedBlobReference $reference,
        string $aggregateType,
        string $aggregateId,
        int $aggregateVersion,
        string $field,
        string $eventId,
        ?string $targetKey = null,
    ): PermanentBlobReference {
        $staging = Storage::disk($this->stagingDisk());
        $permanent = Storage::disk($this->permanentDisk());
        $targetKey ??= $this->permanentKeyFor($reference, $aggregateType, $aggregateId, $aggregateVersion, $field, $eventId);

        if (! $staging->exists($reference->stagingKey)) {
            throw new \RuntimeException(sprintf('Staged blob [%s] no longer exists.', $reference->stagingKey));
        }

        $stream = $staging->readStream($reference->stagingKey);

        if ($stream === false) {
            throw new \RuntimeException(sprintf('Unable to read staged blob [%s].', $reference->stagingKey));
        }

        $permanent->writeStream($targetKey, $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }

        $this->deleteStagedBlob($reference);

        return new PermanentBlobReference(
            key: $targetKey,
            originalFilename: $reference->originalFilename,
            contentType: $reference->contentType,
            sizeBytes: $reference->sizeBytes,
            checksum: $reference->checksum,
        );
    }

    public function deleteStagedBlob(StagedBlobReference|string $reference): void
    {
        $key = is_string($reference) ? $reference : $reference->stagingKey;

        Storage::disk($this->stagingDisk())->delete($key);
    }

    public function deleteStagedBlobs(array $references): void
    {
        $keys = array_map(
            fn ($ref) => is_string($ref) ? $ref : $ref->stagingKey,
            $references,
        );

        Storage::disk($this->stagingDisk())->delete($keys);
    }

    public function stagedUrl(StagedBlobReference $reference): string
    {
        return $this->urlFor($this->stagingDisk(), $reference->stagingKey);
    }

    public function publicUrl(PermanentBlobReference|string $reference): string
    {
        $key = is_string($reference) ? $reference : $reference->key;
        $cdn = trim((string) ($this->config['cdn_base_url'] ?? ''));

        if ($cdn !== '') {
            return rtrim($cdn, '/').'/'.ltrim($key, '/');
        }

        return $this->urlFor($this->permanentDisk(), $key);
    }

    protected function stagingDisk(): string
    {
        return (string) ($this->config['staging_disk'] ?? config('filesystems.default'));
    }

    protected function permanentDisk(): string
    {
        return (string) ($this->config['permanent_disk'] ?? config('filesystems.default'));
    }

    protected function stagingDirectory(?string $context = null): string
    {
        $base = trim((string) ($this->config['staging_prefix'] ?? 'staging'), '/');

        return trim($base.'/'.trim((string) $context, '/'), '/');
    }

    protected function permanentPrefix(): string
    {
        return trim((string) ($this->config['permanent_prefix'] ?? 'permanent'), '/');
    }

    protected function stagingFilename(string $originalFilename): string
    {
        return Str::uuid7()->toString().'-'.$this->sanitizeFilename($originalFilename);
    }

    protected function permanentKeyFor(
        StagedBlobReference $reference,
        string $aggregateType,
        string $aggregateId,
        int $aggregateVersion,
        string $field,
        string $eventId,
    ): string {
        return implode('/', array_filter([
            $this->permanentPrefix(),
            trim($aggregateType, '/'),
            trim($aggregateId, '/'),
            (string) $aggregateVersion,
            trim(str_replace('.', '/', $field), '/'),
            $eventId.'-'.$this->sanitizeFilename($reference->originalFilename),
        ]));
    }

    protected function sanitizeFilename(string $filename): string
    {
        $sanitized = trim((string) Str::of($filename)
            ->ascii()
            ->replaceMatches('/[^A-Za-z0-9.\-_]+/', '-')
            ->trim('-'));

        return $sanitized !== '' ? $sanitized : 'blob';
    }

    protected function urlFor(string $disk, string $key): string
    {
        return Storage::disk($disk)->url($key);
    }
}
