<?php

namespace Init\Seo\Services;

use Illuminate\Support\Facades\Storage;
use Init\Seo\Models\SeoPage;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\SitemapIndex;
use Spatie\Sitemap\Tags\Url;

class SitemapService
{
    public function __construct(private readonly SeoMetaService $seoMetaService)
    {
    }

    public function generateSitemap(): void
    {
        if (! Storage::disk('public')->exists('sitemap')) {
            Storage::disk('public')->makeDirectory('sitemap');
        }

        $sitemapIndex = SitemapIndex::create();
        $sitemapIndex->add($this->createPagesSitemap());
        $sitemapIndex->writeToFile(storage_path('app/public/sitemap/sitemap.xml'));
    }

    private function createPagesSitemap(): string
    {
        $pagesSitemap = Sitemap::create();
        $seoPages = SeoPage::query()->where('include_in_sitemap', true)->get();

        foreach ($seoPages as $seoPage) {
            $seoData = $this->seoMetaService->getEntitySeoData($seoPage);

            $pagesSitemap->add(
                Url::create(rtrim((string) config('seo.frontend_url'), '/') . $seoPage->path)
                    ->setLastModificationDate(now())
                    ->setChangeFrequency('daily')
                    ->setPriority($seoData?->priority ?? 0),
            );
        }

        return $this->saveSitemap($pagesSitemap, 'pages-sitemap.xml');
    }

    private function saveSitemap(Sitemap $sitemap, string $filename): string
    {
        $sitemap->writeToFile(storage_path("app/public/sitemap/{$filename}"));

        return rtrim((string) config('seo.frontend_url'), '/') . "/sitemap/{$filename}";
    }
}
