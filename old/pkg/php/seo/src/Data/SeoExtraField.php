<?php

namespace Init\Seo\Data;

final readonly class SeoExtraField
{
    public function __construct(
        public string $key,
        public string|int|float|array|bool|null $value,
    ) {}
}
