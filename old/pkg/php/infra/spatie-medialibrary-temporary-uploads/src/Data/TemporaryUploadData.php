<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads\Data;

use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;
use Spatie\LaravelData\Data;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class TemporaryUploadData extends Data
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public string $id,
        public string $kind,
        public string $url,
        public string $previewUrl,
        public ?string $name,
        public ?string $fileName,
        public ?string $mimeType,
        public ?int $size,
        public ?string $extension,
        public ?int $width,
        public ?int $height,
        public ?string $context,
        public array $metadata,
        public ?string $expiresAt,
        public ?string $uploadedAt,
    ) {
    }

    public static function fromModel(TemporaryUpload $temporaryUpload, ?Media $media = null): self
    {
        $media ??= $temporaryUpload->getFirstMedia($temporaryUpload->collectionName());

        return new self(
            id: $temporaryUpload->uuid,
            kind: 'temporary-upload',
            url: $media?->getUrl() ?? '',
            previewUrl: $media?->getUrl() ?? '',
            name: $media?->name ?? pathinfo($temporaryUpload->original_file_name, PATHINFO_FILENAME),
            fileName: $media?->file_name ?? $temporaryUpload->original_file_name,
            mimeType: $media?->mime_type ?? $temporaryUpload->mime_type,
            size: $media?->size !== null ? (int) $media->size : (int) $temporaryUpload->size,
            extension: $media?->extension ?? pathinfo($temporaryUpload->original_file_name, PATHINFO_EXTENSION) ?: null,
            width: $temporaryUpload->width,
            height: $temporaryUpload->height,
            context: $temporaryUpload->context,
            metadata: $temporaryUpload->metadata ?? [],
            expiresAt: $temporaryUpload->expires_at?->toISOString(),
            uploadedAt: $temporaryUpload->created_at?->toISOString(),
        );
    }
}
