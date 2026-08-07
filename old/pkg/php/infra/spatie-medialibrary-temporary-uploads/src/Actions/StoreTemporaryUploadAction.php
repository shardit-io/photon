<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Init\Spatie\MediaLibrary\TemporaryUploads\Data\TemporaryUploadData;
use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;

class StoreTemporaryUploadAction
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function execute(
        UploadedFile $file,
        ?Authenticatable $owner = null,
        ?string $context = null,
        array $metadata = [],
    ): TemporaryUploadData {
        [$width, $height] = $this->resolveImageSize($file);

        $temporaryUpload = new TemporaryUpload([
            'uuid' => (string) Str::uuid(),
            'original_file_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType() ?: $file->getMimeType(),
            'size' => $file->getSize() ?: 0,
            'width' => $width,
            'height' => $height,
            'context' => $context,
            'metadata' => $metadata,
            'expires_at' => CarbonImmutable::now()->addHours(
                (int) config('spatie-medialibrary-temporary-uploads.ttl_hours', 24 * 30),
            ),
        ]);

        if ($owner !== null) {
            $temporaryUpload->uploadedBy()->associate($owner);
        }

        $temporaryUpload->save();

        $media = $temporaryUpload
            ->addMedia($file)
            ->usingName(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME))
            ->usingFileName(
                sprintf(
                    '%s.%s',
                    Str::ulid(),
                    $file->extension() ?: $file->clientExtension() ?: 'bin',
                ),
            )
            ->withCustomProperties(
                array_filter([
                    'width' => $width,
                    'height' => $height,
                ], static fn (mixed $value): bool => $value !== null),
            )
            ->toMediaCollection(
                (string) config('spatie-medialibrary-temporary-uploads.collection', 'temporary-uploads'),
                (string) config('spatie-medialibrary-temporary-uploads.disk', 'public'),
            );

        return TemporaryUploadData::fromModel($temporaryUpload->refresh(), $media);
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    protected function resolveImageSize(UploadedFile $file): array
    {
        $path = $file->getRealPath();

        if ($path === false) {
            return [null, null];
        }

        $dimensions = @getimagesize($path);

        if (! is_array($dimensions)) {
            return [null, null];
        }

        return [
            isset($dimensions[0]) ? (int) $dimensions[0] : null,
            isset($dimensions[1]) ? (int) $dimensions[1] : null,
        ];
    }
}
