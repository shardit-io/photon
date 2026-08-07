<?php

namespace Init\SeoPhoton\Support;

use Init\Seo\Enums\SeoArrayAction;
use Init\Seo\Enums\SeoMediaAction;
use Init\Seo\Enums\SeoMediaCollection;
use Init\Seo\Enums\SeoValueAction;
use Init\Seo\Models\SeoMeta;
use Init\Seo\Models\SeoMetaGlobalTemplate;
use Init\Seo\Models\SeoMetaResourceTemplate;
use Init\Seo\Services\SeoMetaResourceTemplateResolver;
use Init\Settings\Support\LocaleRegistry;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class SeoPhotonSettingsPayloadFactory
{
    public function __construct(
        protected SeoMetaResourceTemplateResolver $resourceTemplateResolver,
        protected LocaleRegistry $localeRegistry,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function fromSeoMeta(
        ?SeoMeta $seoMeta,
        ?string $resourceType,
        mixed $scopes = [],
        array $extra = [],
    ): array {
        return [
            ...$this->basePayload($seoMeta),
            ...$extra,
            'resourceTemplateOptions' => $this->resourceTemplateResolver->optionsForResourceType($resourceType, $scopes),
            'seoMetaResourceTemplateId' => $seoMeta?->seo_meta_resource_template_id
                ?? $this->resourceTemplateResolver->defaultTemplateIdForResourceType($resourceType, $scopes),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function fromResourceTemplate(
        ?SeoMetaResourceTemplate $resourceTemplate,
        array $extra = [],
    ): array {
        $payload = [
            ...$this->basePayload($resourceTemplate),
            ...$extra,
            'globalTemplateOptions' => SeoMetaGlobalTemplate::query()
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all(),
            'seoMetaGlobalTemplateId' => $resourceTemplate?->seo_meta_global_template_id
                ?? SeoMetaGlobalTemplate::query()
                    ->orderByDesc('is_default')
                    ->orderBy('created_at')
                    ->value('id'),
        ];

        unset($payload['locale']);

        return $payload;
    }

    /**
     * @param SeoMeta|SeoMetaResourceTemplate|null $model
     * @return array<string, mixed>
     */
    protected function basePayload(
        SeoMeta|SeoMetaResourceTemplate|null $model,
    ): array {
        return [
            'locale' => $this->normalizeLocale($model?->locale),
            'priority' => $model?->priority,
            'priorityAction' => $this->enumValue($model?->priority_action, SeoValueAction::Embedded->value),
            'title' => $model?->title,
            'titleAction' => $this->enumValue($model?->title_action, SeoValueAction::Embedded->value),
            'description' => $model?->description,
            'descriptionAction' => $this->enumValue($model?->description_action, SeoValueAction::Embedded->value),
            'descriptionMaxLength' => $model?->description_max_length,
            'keywords' => $model?->keywords ?? [],
            'keywordsAction' => $this->enumValue($model?->keywords_action, SeoArrayAction::Add->value),
            'canonicalUrl' => $model?->canonical_url,
            'canonicalUrlAction' => $this->enumValue($model?->canonical_url_action, SeoValueAction::Embedded->value),
            'robots' => $model?->robots,
            'robotsAction' => $this->enumValue($model?->robots_action, SeoValueAction::Embedded->value),
            'jsonLd' => $model?->json_ld,
            'jsonLdAction' => $this->enumValue($model?->json_ld_action, SeoArrayAction::Add->value),
            'ogTitle' => $model?->og_title,
            'ogTitleAction' => $this->enumValue($model?->og_title_action, SeoValueAction::Embedded->value),
            'ogDescription' => $model?->og_description,
            'ogDescriptionAction' => $this->enumValue($model?->og_description_action, SeoValueAction::Embedded->value),
            'ogType' => $model?->og_type,
            'ogTypeAction' => $this->enumValue($model?->og_type_action, SeoValueAction::Embedded->value),
            'ogUrl' => $model?->og_url,
            'ogUrlAction' => $this->enumValue($model?->og_url_action, SeoValueAction::Embedded->value),
            'ogImage' => $this->mediaPayload($model, SeoMediaCollection::OgImage),
            'ogImageAction' => $this->enumValue($model?->og_image_action, SeoMediaAction::ResourceOrEmbedded->value),
            'twitterTitle' => $model?->twitter_title,
            'twitterTitleAction' => $this->enumValue($model?->twitter_title_action, SeoValueAction::Embedded->value),
            'twitterDescription' => $model?->twitter_description,
            'twitterDescriptionAction' => $this->enumValue($model?->twitter_description_action, SeoValueAction::Embedded->value),
            'twitterImage' => $this->mediaPayload($model, SeoMediaCollection::TwitterImage),
            'twitterImageAction' => $this->enumValue($model?->twitter_image_action, SeoMediaAction::ResourceOrEmbedded->value),
        ];
    }

    protected function enumValue(mixed $value, string $default): string
    {
        if (is_object($value) && property_exists($value, 'value') && is_string($value->value)) {
            return $value->value;
        }

        return is_string($value) && filled($value)
            ? $value
            : $default;
    }

    /**
     * @param SeoMeta|SeoMetaResourceTemplate|null $model
     * @return array<string, mixed>|null
     */
    protected function mediaPayload(
        SeoMeta|SeoMetaResourceTemplate|null $model,
        SeoMediaCollection $collection,
    ): ?array {
        if (! $model instanceof SeoMeta && ! $model instanceof SeoMetaResourceTemplate) {
            return null;
        }

        /** @var Media|null $media */
        $media = $model->getFirstMedia($collection->value);

        if (! $media instanceof Media) {
            return null;
        }

        return [
            'kind' => 'media',
            'temporaryUploadId' => null,
            'mediaId' => (string) $media->getKey(),
            'url' => $media->getUrl(),
            'previewUrl' => $media->hasGeneratedConversion('thumb')
                ? $media->getUrl('thumb')
                : $media->getUrl(),
            'name' => $media->name,
            'fileName' => $media->file_name,
            'mimeType' => $media->mime_type,
            'size' => (int) $media->size,
            'extension' => $media->extension,
            'width' => $media->getCustomProperty('width'),
            'height' => $media->getCustomProperty('height'),
        ];
    }

    protected function normalizeLocale(?string $locale): string
    {
        return is_string($locale) && trim($locale) !== ''
            ? trim($locale)
            : $this->localeRegistry->default()['code'];
    }
}
