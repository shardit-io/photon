<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads\Actions;

use Illuminate\Support\Carbon;
use Init\Spatie\MediaLibrary\TemporaryUploads\Contracts\TemporaryUploadConsumer;
use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;
use RuntimeException;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ConsumeTemporaryUploadAction implements TemporaryUploadConsumer
{
    public function consume(
        string $temporaryUploadUuid,
        HasMedia $target,
        string $collectionName,
        array $customProperties = [],
    ): Media {
        $temporaryUpload = TemporaryUpload::query()
            ->where('uuid', $temporaryUploadUuid)
            ->first();

        if ($temporaryUpload === null) {
            throw new RuntimeException('Temporary upload not found.');
        }

        if ($temporaryUpload->hasExpired()) {
            throw new RuntimeException('Temporary upload has expired.');
        }

        $temporaryMedia = $temporaryUpload->getFirstMedia($temporaryUpload->collectionName());

        if ($temporaryMedia === null) {
            throw new RuntimeException('Temporary upload media is missing.');
        }

        $targetMedia = $target->copyMedia($temporaryMedia->getPath())
            ->usingName($temporaryMedia->name)
            ->usingFileName($temporaryMedia->file_name)
            ->withCustomProperties(array_filter([
                ...$temporaryMedia->custom_properties,
                ...$customProperties,
            ], static fn (mixed $value): bool => $value !== null))
            ->toMediaCollection($collectionName);

        $temporaryUpload->forceFill([
            'consumed_at' => Carbon::now(),
        ])->save();

        $temporaryUpload->clearMediaCollection($temporaryUpload->collectionName());
        $temporaryUpload->delete();

        return $targetMedia;
    }
}
