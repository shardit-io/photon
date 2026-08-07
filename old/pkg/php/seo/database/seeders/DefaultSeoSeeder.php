<?php

namespace Init\Seo\Database\Seeders;

use Init\Core\Database\PackageSeeder;
use Init\Seo\Models\SeoMetaGlobalTemplate;
use Init\Seo\Models\SeoMetaResourceTemplate;
use Init\Seo\Models\SeoPage;

class DefaultSeoSeeder extends PackageSeeder
{
    public function run(): void
    {
        $globalTemplate = SeoMetaGlobalTemplate::query()->updateOrCreate(
            ['code' => 'default'],
            [
                'name' => 'Глобальный SEO шаблон по умолчанию',
                'is_default' => true,
                'title' => '{{ EMBEDDED ? EMBEDDED ~ " | Website" : "Website" }}',
                'description' => '{{ EMBEDDED ?? "Страница сайта" }}',
                'description_max_length' => '300',
                'og_title' => '{{ EMBEDDED ?? "Website" }}',
                'og_description' => '{{ EMBEDDED ?? "Страница сайта" }}',
                'og_type' => '{{ EMBEDDED ?? "website" }}',
                'twitter_title' => '{{ EMBEDDED ?? "Website" }}',
                'twitter_description' => '{{ EMBEDDED ?? "Страница сайта" }}',
                'canonical_url' => '{{ EMBEDDED ?? "" }}',
                'priority' => '0.5',
            ],
        );

        $pageTemplate = SeoMetaResourceTemplate::query()->updateOrCreate(
            ['code' => 'seo_page'],
            [
                'name' => 'Шаблон SEO страницы',
                'resource_type' => SeoPage::class,
                'seo_meta_global_template_id' => $globalTemplate->id,
                'is_default' => true,
                'title' => '{{ EMBEDDED ?? "Страница" }}',
                'description' => '{{ EMBEDDED ?? "" }}',
                'canonical_url' => '{{ EMBEDDED ?? path }}',
                'og_type' => 'website',
                'priority' => '0.5',
            ],
        );

        $homePage = SeoPage::query()->updateOrCreate(
            ['path' => '/'],
            ['include_in_sitemap' => true],
        );

        $homePage->seoMeta()->updateOrCreate(
            [
                'seoable_type' => SeoPage::class,
                'seoable_id' => $homePage->id,
                'locale' => null,
            ],
            [
                'seo_meta_resource_template_id' => $pageTemplate->id,
                'title' => 'Главная',
                'description' => 'Главная страница проекта.',
                'canonical_url' => '/',
                'og_title' => 'Главная',
                'og_description' => 'Главная страница проекта.',
                'og_type' => 'website',
                'twitter_title' => 'Главная',
                'twitter_description' => 'Главная страница проекта.',
                'priority' => '1.0',
            ],
        );
    }
}
