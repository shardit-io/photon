<?php

namespace Init\Seo\Support;

use Init\Seo\Enums\SeoMediaField;

final class SeoFieldConfig
{
    public const VALUE_FIELDS = [
        'title',
        'description',
        'canonical_url',
        'robots',
        'og_title',
        'og_description',
        'og_type',
        'og_url',
        'twitter_title',
        'twitter_description',
        'priority',
    ];

    public const ARRAY_FIELDS = [
        'keywords',
        'json_ld',
    ];

    /**
     * @return array<int, string>
     */
    public static function valueFields(): array
    {
        return self::VALUE_FIELDS;
    }

    /**
     * @return array<int, string>
     */
    public static function arrayFields(): array
    {
        return self::ARRAY_FIELDS;
    }

    /**
     * @return array<int, SeoMediaField>
     */
    public static function mediaFields(): array
    {
        return SeoMediaField::cases();
    }
}
