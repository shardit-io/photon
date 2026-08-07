<?php

namespace Init\PublicationSeo\Database\Seeders;

use Init\Core\Database\PackageSeeder;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Seo\Models\SeoMetaGlobalTemplate;
use Init\Seo\Models\SeoMetaResourceTemplate;
use Init\Taxonomy\Models\TaxonomyTerm;

class DefaultPublicationSeoTemplatesSeeder extends PackageSeeder
{
    public function run(): void
    {
        $globalTemplateId = SeoMetaGlobalTemplate::query()
            ->orderByDesc('is_default')
            ->orderBy('created_at')
            ->value('id');

        SeoMetaResourceTemplate::query()->updateOrCreate(
            ['code' => 'publication_default'],
            [
                'name' => 'SEO шаблон публикаций',
                'resource_type' => Publication::class,
                'scope_key' => null,
                'scope_value' => null,
                'seo_meta_global_template_id' => $globalTemplateId,
                'is_default' => true,
                'title' => '{{ title }}',
                'description' => '{{ excerpt ?? title }}',
                'canonical_url' => '/{{ entity_code }}/{{ slug }}',
                'og_title' => '{{ title }}',
                'og_description' => '{{ excerpt ?? title }}',
                'og_type' => 'article',
                'twitter_title' => '{{ title }}',
                'twitter_description' => '{{ excerpt ?? title }}',
                'priority' => '0.6',
            ],
        );

        foreach (PublicationEntityRegistry::all() as $entityCode => $entity) {
            SeoMetaResourceTemplate::query()->updateOrCreate(
                ['code' => 'publication_' . $entityCode],
                [
                    'name' => 'SEO шаблон публикаций: ' . $entity['label'],
                    'resource_type' => Publication::class,
                    'scope_key' => 'entity_code',
                    'scope_value' => $entityCode,
                    'seo_meta_global_template_id' => $globalTemplateId,
                    'is_default' => true,
                    'title' => '{{ title }} | ' . $entity['label'],
                    'description' => '{{ excerpt ?? title }}',
                    'canonical_url' => '/' . $entityCode . '/{{ slug }}',
                    'og_title' => '{{ title }}',
                    'og_description' => '{{ excerpt ?? title }}',
                    'og_type' => 'article',
                    'twitter_title' => '{{ title }}',
                    'twitter_description' => '{{ excerpt ?? title }}',
                    'priority' => '0.6',
                ],
            );

            SeoMetaResourceTemplate::query()->updateOrCreate(
                ['code' => 'publication_category_term_' . $entityCode],
                [
                    'name' => 'SEO шаблон категорий публикаций: ' . $entity['label'],
                    'resource_type' => TaxonomyTerm::class,
                    'scope_key' => 'taxonomy_code',
                    'scope_value' => $entity['category_taxonomy_code'],
                    'seo_meta_global_template_id' => $globalTemplateId,
                    'is_default' => true,
                    'title' => '{{ name }} | ' . $entity['label'],
                    'description' => '{{ description ?? name }}',
                    'og_title' => '{{ name }}',
                    'og_description' => '{{ description ?? name }}',
                    'og_type' => 'website',
                    'twitter_title' => '{{ name }}',
                    'twitter_description' => '{{ description ?? name }}',
                    'priority' => '0.4',
                ],
            );

            SeoMetaResourceTemplate::query()->updateOrCreate(
                ['code' => 'publication_tag_term_' . $entityCode],
                [
                    'name' => 'SEO шаблон тегов публикаций: ' . $entity['label'],
                    'resource_type' => TaxonomyTerm::class,
                    'scope_key' => 'taxonomy_code',
                    'scope_value' => $entity['tag_taxonomy_code'],
                    'seo_meta_global_template_id' => $globalTemplateId,
                    'is_default' => true,
                    'title' => '{{ name }} | ' . $entity['label'],
                    'description' => '{{ description ?? name }}',
                    'og_title' => '{{ name }}',
                    'og_description' => '{{ description ?? name }}',
                    'og_type' => 'website',
                    'twitter_title' => '{{ name }}',
                    'twitter_description' => '{{ description ?? name }}',
                    'priority' => '0.3',
                ],
            );
        }
    }
}
