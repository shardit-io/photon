<?php

namespace Init\Seo\Models\Concerns;

use Init\Seo\Enums\SeoMediaCollection;

trait HasSeoMediaCollections
{
    protected function registerSeoMediaCollections(): void
    {
        $this
            ->addMediaCollection(SeoMediaCollection::OgImage->value)
            ->singleFile();

        $this
            ->addMediaCollection(SeoMediaCollection::TwitterImage->value)
            ->singleFile();
    }
}
