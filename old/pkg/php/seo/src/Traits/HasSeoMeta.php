<?php

namespace Init\Seo\Traits;

use Illuminate\Database\Eloquent\Relations\MorphOne;
use Init\Seo\Models\SeoMeta;

trait HasSeoMeta
{
    public function seoMeta(): MorphOne
    {
        return $this->morphOne(SeoMeta::class, 'seoable');
    }
}
