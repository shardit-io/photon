<?php

namespace Init\SeoPhoton\Support;

use Init\Seo\Enums\SeoArrayAction;
use Init\Seo\Enums\SeoMediaAction;
use Init\Seo\Enums\SeoMediaCollection;
use Init\Seo\Enums\SeoValueAction;
use Init\Seo\Models\SeoMeta;
use Init\Seo\Models\SeoMetaResourceTemplate;
use Init\Spatie\MediaLibrary\TemporaryUploads\Contracts\TemporaryUploadConsumer;
use Init\Settings\Support\LocaleRegistry;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class SeoPhotonSettingsPersister
{
    public function __construct(
        protected TemporaryUploadConsumer $temporaryUploadConsumer,
        protected LocaleRegistry $localeRegistry,
    ) {
    }

    public function syncSeoMeta(SeoMeta $seoMeta, array $value): void
    {
        $seoMeta->forceFill([
            'locale' => $this->nullableString($value['locale'] ?? null) ?? $this->localeRegistry->default()['code'],
            'seo_meta_resource_template_id' => $this->nullableString($value['seoMetaResourceTemplateId'] ?? null),
            'priority' => $this->nullableString($value['priority'] ?? null),
            'priority_action' => $this->enumInput($value['priorityAction'] ?? null, SeoValueAction::Embedded->value),
            'title' => $this->nullableString($value['title'] ?? null),
            'title_action' => $this->enumInput($value['titleAction'] ?? null, SeoValueAction::Embedded->value),
            'description' => $this->nullableString($value['description'] ?? null),
            'description_action' => $this->enumInput($value['descriptionAction'] ?? null, SeoValueAction::Embedded->value),
            'description_max_length' => $this->nullableString($value['descriptionMaxLength'] ?? null),
            'keywords' => $this->stringArray($value['keywords'] ?? []),
            'keywords_action' => $this->enumInput($value['keywordsAction'] ?? null, SeoArrayAction::Add->value),
            'canonical_url' => $this->nullableString($value['canonicalUrl'] ?? null),
            'canonical_url_action' => $this->enumInput($value['canonicalUrlAction'] ?? null, SeoValueAction::Embedded->value),
            'robots' => $this->nullableString($value['robots'] ?? null),
            'robots_action' => $this->enumInput($value['robotsAction'] ?? null, SeoValueAction::Embedded->value),
            'json_ld' => $this->nullableArray($value['jsonLd'] ?? null),
            'json_ld_action' => $this->enumInput($value['jsonLdAction'] ?? null, SeoArrayAction::Add->value),
            'og_title' => $this->nullableString($value['ogTitle'] ?? null),
            'og_title_action' => $this->enumInput($value['ogTitleAction'] ?? null, SeoValueAction::Embedded->value),
            'og_description' => $this->nullableString($value['ogDescription'] ?? null),
            'og_description_action' => $this->enumInput($value['ogDescriptionAction'] ?? null, SeoValueAction::Embedded->value),
            'og_type' => $this->nullableString($value['ogType'] ?? null),
            'og_type_action' => $this->enumInput($value['ogTypeAction'] ?? null, SeoValueAction::Embedded->value),
            'og_url' => $this->nullableString($value['ogUrl'] ?? null),
            'og_url_action' => $this->enumInput($value['ogUrlAction'] ?? null, SeoValueAction::Embedded->value),
            'og_image_action' => $this->enumInput($value['ogImageAction'] ?? null, SeoMediaAction::ResourceOrEmbedded->value),
            'twitter_title' => $this->nullableString($value['twitterTitle'] ?? null),
            'twitter_title_action' => $this->enumInput($value['twitterTitleAction'] ?? null, SeoValueAction::Embedded->value),
            'twitter_description' => $this->nullableString($value['twitterDescription'] ?? null),
            'twitter_description_action' => $this->enumInput($value['twitterDescriptionAction'] ?? null, SeoValueAction::Embedded->value),
            'twitter_image_action' => $this->enumInput($value['twitterImageAction'] ?? null, SeoMediaAction::ResourceOrEmbedded->value),
        ]);
        $seoMeta->save();

        $this->syncMedia($seoMeta, SeoMediaCollection::OgImage, $value['ogImage'] ?? null);
        $this->syncMedia($seoMeta, SeoMediaCollection::TwitterImage, $value['twitterImage'] ?? null);
    }

    public function syncResourceTemplate(SeoMetaResourceTemplate $resourceTemplate, array $value): void
    {
        $resourceTemplate->forceFill([
            'seo_meta_global_template_id' => $this->nullableString($value['seoMetaGlobalTemplateId'] ?? null),
            'priority' => $this->nullableString($value['priority'] ?? null),
            'priority_action' => $this->enumInput($value['priorityAction'] ?? null, SeoValueAction::Embedded->value),
            'title' => $this->nullableString($value['title'] ?? null),
            'title_action' => $this->enumInput($value['titleAction'] ?? null, SeoValueAction::Embedded->value),
            'description' => $this->nullableString($value['description'] ?? null),
            'description_action' => $this->enumInput($value['descriptionAction'] ?? null, SeoValueAction::Embedded->value),
            'description_max_length' => $this->nullableString($value['descriptionMaxLength'] ?? null),
            'keywords' => $this->stringArray($value['keywords'] ?? []),
            'keywords_action' => $this->enumInput($value['keywordsAction'] ?? null, SeoArrayAction::Add->value),
            'canonical_url' => $this->nullableString($value['canonicalUrl'] ?? null),
            'canonical_url_action' => $this->enumInput($value['canonicalUrlAction'] ?? null, SeoValueAction::Embedded->value),
            'robots' => $this->nullableString($value['robots'] ?? null),
            'robots_action' => $this->enumInput($value['robotsAction'] ?? null, SeoValueAction::Embedded->value),
            'json_ld' => $this->nullableArray($value['jsonLd'] ?? null),
            'json_ld_action' => $this->enumInput($value['jsonLdAction'] ?? null, SeoArrayAction::Add->value),
            'og_title' => $this->nullableString($value['ogTitle'] ?? null),
            'og_title_action' => $this->enumInput($value['ogTitleAction'] ?? null, SeoValueAction::Embedded->value),
            'og_description' => $this->nullableString($value['ogDescription'] ?? null),
            'og_description_action' => $this->enumInput($value['ogDescriptionAction'] ?? null, SeoValueAction::Embedded->value),
            'og_type' => $this->nullableString($value['ogType'] ?? null),
            'og_type_action' => $this->enumInput($value['ogTypeAction'] ?? null, SeoValueAction::Embedded->value),
            'og_url' => $this->nullableString($value['ogUrl'] ?? null),
            'og_url_action' => $this->enumInput($value['ogUrlAction'] ?? null, SeoValueAction::Embedded->value),
            'og_image_action' => $this->enumInput($value['ogImageAction'] ?? null, SeoMediaAction::ResourceOrEmbedded->value),
            'twitter_title' => $this->nullableString($value['twitterTitle'] ?? null),
            'twitter_title_action' => $this->enumInput($value['twitterTitleAction'] ?? null, SeoValueAction::Embedded->value),
            'twitter_description' => $this->nullableString($value['twitterDescription'] ?? null),
            'twitter_description_action' => $this->enumInput($value['twitterDescriptionAction'] ?? null, SeoValueAction::Embedded->value),
            'twitter_image_action' => $this->enumInput($value['twitterImageAction'] ?? null, SeoMediaAction::ResourceOrEmbedded->value),
        ]);
        $resourceTemplate->save();

        $this->syncMedia($resourceTemplate, SeoMediaCollection::OgImage, $value['ogImage'] ?? null);
        $this->syncMedia($resourceTemplate, SeoMediaCollection::TwitterImage, $value['twitterImage'] ?? null);
    }

    protected function enumInput(mixed $value, string $default): string
    {
        return is_string($value) && filled($value)
            ? $value
            : $default;
    }

    protected function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== ''
            ? trim($value)
            : null;
    }

    /**
     * @return array<int, string>
     */
    protected function stringArray(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(
            array_map(
                fn (mixed $item): string => trim((string) $item),
                $value,
            ),
            static fn (string $item): bool => $item !== '',
        ));
    }

    /**
     * @return array<string, mixed>|array<int, mixed>|null
     */
    protected function nullableArray(mixed $value): ?array
    {
        return is_array($value) && $value !== []
            ? $value
            : null;
    }

    protected function syncMedia(
        SeoMeta|SeoMetaResourceTemplate $model,
        SeoMediaCollection $collection,
        mixed $value,
    ): void {
        if (blank($value)) {
            $model->clearMediaCollection($collection->value);

            return;
        }

        if (is_string($value) && filter_var($value, FILTER_VALIDATE_URL)) {
            $model->clearMediaCollection($collection->value);
            $model->addMediaFromUrl($value)->toMediaCollection($collection->value);

            return;
        }

        if (! is_array($value)) {
            return;
        }

        $temporaryUploadId = $value['temporaryUploadId'] ?? null;
        $mediaId = $value['mediaId'] ?? null;
        $url = $value['url'] ?? null;

        if (is_string($temporaryUploadId) && filled($temporaryUploadId)) {
            $model->clearMediaCollection($collection->value);
            $this->temporaryUploadConsumer->consume(
                $temporaryUploadId,
                $model,
                $collection->value,
            );

            return;
        }

        /** @var Media|null $currentMedia */
        $currentMedia = $model->getFirstMedia($collection->value);

        if ($currentMedia instanceof Media && (string) $currentMedia->getKey() === (string) $mediaId) {
            return;
        }

        if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL)) {
            $model->clearMediaCollection($collection->value);
            $model->addMediaFromUrl($url)->toMediaCollection($collection->value);
        }
    }
}
