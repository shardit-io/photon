<?php

namespace Init\Seo\Data;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final readonly class SeoMetaData implements Arrayable, JsonSerializable
{
    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
        public array $keywords = [],
        public ?string $canonicalUrl = null,
        public ?string $robots = null,
        public ?string $ogTitle = null,
        public ?string $ogDescription = null,
        public ?string $ogType = null,
        public ?string $ogUrl = null,
        public ?string $twitterTitle = null,
        public ?string $twitterDescription = null,
        public array $jsonLd = [],
        public ?Media $ogImage = null,
        public ?Media $twitterImage = null,
        public ?float $priority = null,
    ) {
    }

    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'keywords' => $this->keywords,
            'canonical_url' => $this->canonicalUrl,
            'robots' => $this->robots,
            'og_title' => $this->ogTitle,
            'og_description' => $this->ogDescription,
            'og_type' => $this->ogType,
            'og_url' => $this->ogUrl,
            'twitter_title' => $this->twitterTitle,
            'twitter_description' => $this->twitterDescription,
            'json_ld' => $this->jsonLd,
            'og_image' => $this->ogImage?->toArray(),
            'twitter_image' => $this->twitterImage?->toArray(),
            'priority' => $this->priority,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
