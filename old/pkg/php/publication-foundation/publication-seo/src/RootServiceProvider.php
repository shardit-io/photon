<?php

namespace Init\PublicationSeo;

use Init\Core\Database\SeederRegistry;
use Init\Publication\Ext\PublicationFilamentExtRegistry;
use Init\Publication\Models\Publication;
use Init\PublicationSeo\Database\Seeders\RootSeeder;
use Init\PublicationSeo\Filament\Resources\Publications\Components\PublicationSeoPlateEntry;
use Init\PublicationSeo\Filament\Resources\Publications\Components\PublicationSeoSection;
use Init\Seo\Models\SeoMeta;
use Init\Seo\Support\SeoResourceTemplateScopeRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('publication-seo')
            ->hasViews();
    }

    public function packageRegistered(): void
    {
        PublicationFilamentExtRegistry::registerFormComponent(
            PublicationSeoPlateEntry::make(),
        );

        PublicationFilamentExtRegistry::registerFormComponent(
            static fn () => PublicationSeoSection::make(),
        );

        SeederRegistry::registerIfNotExists('init/publication-seo', [
            RootSeeder::class,
        ]);
    }

    public function packageBooted(): void
    {
        Publication::resolveRelationUsing('seoMeta', function (Publication $publication) {
            return $publication->morphOne(SeoMeta::class, 'seoable');
        });

        SeoResourceTemplateScopeRegistry::register(
            Publication::class,
            fn (Publication $publication): array => filled($publication->entity_code)
                ? ['entity_code' => (string) $publication->entity_code]
                : [],
        );
    }
}
