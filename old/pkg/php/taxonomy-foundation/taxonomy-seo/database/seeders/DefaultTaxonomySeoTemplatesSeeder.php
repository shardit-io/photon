<?php

namespace Init\TaxonomySeo\Database\Seeders;

use Init\Core\Database\PackageSeeder;
use Init\Seo\Models\SeoMetaGlobalTemplate;
use Init\Seo\Models\SeoMetaResourceTemplate;
use Init\Taxonomy\Models\TaxonomyTerm;

class DefaultTaxonomySeoTemplatesSeeder extends PackageSeeder
{
    public function run(): void
    {
        $globalTemplateId = SeoMetaGlobalTemplate::query()
            ->orderByDesc('is_default')
            ->orderBy('created_at')
            ->value('id');

        SeoMetaResourceTemplate::query()->updateOrCreate(
            ['code' => 'taxonomy_term_default'],
            [
                'name' => 'SEO шаблон терминов таксономии',
                'resource_type' => TaxonomyTerm::class,
                'scope_key' => null,
                'scope_value' => null,
                'seo_meta_global_template_id' => $globalTemplateId,
                'is_default' => true,
                'title' => '{{ name }}',
                'description' => '{{ description ?? name }}',
                'og_title' => '{{ name }}',
                'og_description' => '{{ description ?? name }}',
                'og_type' => 'website',
                'twitter_title' => '{{ name }}',
                'twitter_description' => '{{ description ?? name }}',
                'priority' => '0.4',
            ],
        );
    }
}
