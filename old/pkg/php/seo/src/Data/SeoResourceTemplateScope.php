<?php

namespace Init\Seo\Data;

final class SeoResourceTemplateScope
{
    public function __construct(
        public readonly string $key,
        public readonly string $value,
    ) {}
}
