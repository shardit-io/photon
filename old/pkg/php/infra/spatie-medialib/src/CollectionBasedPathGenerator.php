<?php

namespace Init\Spatie\MediaLibrary;

use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGenerator;

/**
 * Universal Path Generator for Spatie Media Library
 * 
 * Automatically organizes media files by model name and collection name.
 * 
 * Structure: {model_name}/{collection_name}/{media_id}/
 * 
 * Examples:
 * - Country model with 'flag' collection -> country/flag/1/
 * - Contact model with 'avatar' collection -> contact/avatar/1/
 * - Product model with 'images' collection -> product/images/1/
 * 
 * @see /packages/php/core/docs/CollectionBasedPathGenerator.md for detailed documentation
 */
class CollectionBasedPathGenerator implements PathGenerator
{
    public function getPath(Media $media): string
    {
        return $this->getBasePath($media);
    }

    public function getPathForConversions(Media $media): string
    {
        return $this->getBasePath($media) . 'conversions/';
    }

    public function getPathForResponsiveImages(Media $media): string
    {
        return $this->getBasePath($media) . 'responsive/';
    }

    protected function getBasePath(Media $media): string
    {
        $modelName = class_basename($media->model_type);
        $collectionName = $media->collection_name;
        $modelFolder = Str::snake($modelName);

        return "{$modelFolder}/{$collectionName}/{$media->id}/";
    }
}
