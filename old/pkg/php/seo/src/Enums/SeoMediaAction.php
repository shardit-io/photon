<?php

namespace Init\Seo\Enums;

enum SeoMediaAction: string
{
    case Force = 'force';
    case Resource = 'resource';
    case ResourceOrEmbedded = 'resource_or_embedded';
}
