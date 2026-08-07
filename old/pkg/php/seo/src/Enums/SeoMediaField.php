<?php

namespace Init\Seo\Enums;

enum SeoMediaField: string
{
    case OgImage = 'og_image';
    case TwitterImage = 'twitter_image';

    public function actionColumn(): string
    {
        return "{$this->value}_action";
    }

    public function collection(): SeoMediaCollection
    {
        return match ($this) {
            self::OgImage => SeoMediaCollection::OgImage,
            self::TwitterImage => SeoMediaCollection::TwitterImage,
        };
    }

    public function resourceAccessor(): string
    {
        return match ($this) {
            self::OgImage => 'getSeoOgImage',
            self::TwitterImage => 'getSeoTwitterImage',
        };
    }
}
