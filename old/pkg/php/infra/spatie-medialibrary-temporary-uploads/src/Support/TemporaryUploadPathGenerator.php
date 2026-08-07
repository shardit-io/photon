<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads\Support;

use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGenerator;

class TemporaryUploadPathGenerator implements PathGenerator
{
    public function getPath(Media $media): string
    {
        return $this->basePath($media);
    }

    public function getPathForConversions(Media $media): string
    {
        return $this->basePath($media) . 'conversions/';
    }

    public function getPathForResponsiveImages(Media $media): string
    {
        return $this->basePath($media) . 'responsive/';
    }

    protected function basePath(Media $media): string
    {
        $uuid = $media->model?->uuid ?? $media->uuid ?? (string) $media->getKey();
        $datePath = now()->format('Y/m/d');

        return sprintf(
            'temporary_uploads/%s/%s/',
            $datePath,
            Str::slug((string) $uuid),
        );
    }
}
