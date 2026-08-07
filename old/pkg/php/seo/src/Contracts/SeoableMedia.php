<?php

namespace Init\Seo\Contracts;

use Spatie\MediaLibrary\MediaCollections\Models\Media;

interface SeoableMedia
{
    public function getSeoOgImage(): ?Media;

    public function getSeoTwitterImage(): ?Media;
}
