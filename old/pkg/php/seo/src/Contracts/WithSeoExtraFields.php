<?php

namespace Init\Seo\Contracts;

use Init\Seo\Data\SeoExtraFields;

interface WithSeoExtraFields
{
    public function getSeoExtraFields(): SeoExtraFields;
}
