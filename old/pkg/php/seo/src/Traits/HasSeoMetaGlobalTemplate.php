<?php

namespace Init\Seo\Traits;

use Illuminate\Database\Eloquent\Relations\MorphOne;
use Init\Seo\Models\SeoMetaGlobalTemplate;

trait HasSeoMetaGlobalTemplate
{
    public function seoMetaGlobalTemplate(): MorphOne
    {
        return $this->morphOne(SeoMetaGlobalTemplate::class, 'templatable');
    }
}
