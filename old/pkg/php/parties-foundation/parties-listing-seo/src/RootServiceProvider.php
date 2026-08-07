<?php

namespace Init\Parties\Listing\Seo;

use Init\Core\Database\SeederRegistry;
use Init\Parties\Listing\Ext\PartyListingFilamentExtRegistry;
use Init\Parties\Listing\Models\PartyListing;
use Init\Parties\Listing\Seo\Database\Seeders\RootSeeder;
use Init\Parties\Listing\Seo\Filament\Resources\Listings\Components\PartyListingSeoPlateEntry;
use Init\Parties\Listing\Seo\Filament\Resources\Listings\Components\PartyListingSeoSection;
use Init\Seo\Models\SeoMeta;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('parties-listing-seo')
            ->hasViews();
    }

    public function packageRegistered(): void
    {
        PartyListingFilamentExtRegistry::registerFormComponent(
            PartyListingSeoPlateEntry::make(),
        );

        PartyListingFilamentExtRegistry::registerFormComponent(
            static fn () => PartyListingSeoSection::make(),
        );

        SeederRegistry::registerIfNotExists('init/parties-listing-seo', [
            RootSeeder::class,
        ]);
    }

    public function packageBooted(): void
    {
        PartyListing::resolveRelationUsing('seoMeta', function (PartyListing $listing) {
            return $listing->morphOne(SeoMeta::class, 'seoable');
        });
    }
}
