<?php

namespace Init\Seo\Traits;

use Spatie\MediaLibrary\MediaCollections\Models\Media;

trait SeoableMediaDefaults
{
    public function getSeoOgImage(): ?Media
    {
        return null;
    }

    public function getSeoTwitterImage(): ?Media
    {
        return null;
    }
}
