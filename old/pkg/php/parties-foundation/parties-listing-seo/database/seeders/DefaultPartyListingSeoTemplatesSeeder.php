<?php

namespace Init\Parties\Listing\Seo\Database\Seeders;

use Init\Core\Database\PackageSeeder;
use Init\Parties\Listing\Models\PartyListing;
use Init\Seo\Models\SeoMetaGlobalTemplate;
use Init\Seo\Models\SeoMetaResourceTemplate;

class DefaultPartyListingSeoTemplatesSeeder extends PackageSeeder
{
    public function run(): void
    {
        $globalTemplateId = SeoMetaGlobalTemplate::query()
            ->orderByDesc('is_default')
            ->orderBy('created_at')
            ->value('id');

        SeoMetaResourceTemplate::query()->updateOrCreate(
            ['code' => 'party_listing_default'],
            [
                'name' => 'SEO шаблон объявлений',
                'resource_type' => PartyListing::class,
                'scope_key' => null,
                'scope_value' => null,
                'seo_meta_global_template_id' => $globalTemplateId,
                'is_default' => true,
                'title' => '{{ display_name }}',
                'description' => '{{ description ?? display_name }}',
                'og_title' => '{{ display_name }}',
                'og_description' => '{{ description ?? display_name }}',
                'og_type' => 'website',
                'twitter_title' => '{{ display_name }}',
                'twitter_description' => '{{ description ?? display_name }}',
                'priority' => '0.6',
            ],
        );
    }
}
