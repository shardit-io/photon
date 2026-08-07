<?php

namespace Init\TaxonomySeo;

use Init\Core\Database\SeederRegistry;
use Init\Seo\Models\SeoMeta;
use Init\Seo\Support\SeoResourceTemplateScopeRegistry;
use Init\Taxonomy\Ext\TaxonomyTermFilamentExtRegistry;
use Init\Taxonomy\Models\TaxonomyTerm;
use Init\TaxonomySeo\Database\Seeders\RootSeeder;
use Init\TaxonomySeo\Filament\Resources\TaxonomyTerms\Components\TaxonomyTermSeoPlateEntry;
use Init\TaxonomySeo\Filament\Resources\TaxonomyTerms\Components\TaxonomyTermSeoSection;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('taxonomy-seo')
            ->hasViews();
    }

    public function packageRegistered(): void
    {
        TaxonomyTermFilamentExtRegistry::registerFormComponent(
            TaxonomyTermSeoPlateEntry::make(),
        );

        TaxonomyTermFilamentExtRegistry::registerFormComponent(
            static fn () => TaxonomyTermSeoSection::make(),
        );

        SeederRegistry::registerIfNotExists('init/taxonomy-seo', [
            RootSeeder::class,
        ]);
    }

    public function packageBooted(): void
    {
        TaxonomyTerm::resolveRelationUsing('seoMeta', function (TaxonomyTerm $term) {
            return $term->morphOne(SeoMeta::class, 'seoable');
        });

        SeoResourceTemplateScopeRegistry::register(
            TaxonomyTerm::class,
            function (TaxonomyTerm $term): array {
                $taxonomyCode = $term->relationLoaded('taxonomy')
                    ? $term->taxonomy?->code
                    : $term->taxonomy()->value('code');

                return filled($taxonomyCode)
                    ? ['taxonomy_code' => (string) $taxonomyCode]
                    : [];
            },
        );
    }
}
