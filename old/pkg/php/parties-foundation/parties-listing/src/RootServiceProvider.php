<?php

namespace Init\Parties\Listing;

use Init\Comment\Models\Comment;
use Init\Comment\Models\CommentRating;
use Illuminate\Support\Facades\Route;
use Init\Core\Database\SeederRegistry;
use Init\Core\Filament\FilamentPluginRegistry;
use Init\Parties\Ext\PartyAddressFilamentExtRegistry;
use Init\Parties\Ext\PartyContactFilamentExtRegistry;
use Init\Parties\Ext\PartyFilamentExtRegistry;
use Init\Parties\Listing\Filament\Resources\Listings\Components\PartyAddressListingPlateEntry;
use Init\Parties\Listing\Filament\Resources\Listings\Components\PartyContactListingPlateEntry;
use Init\Parties\Listing\Filament\Resources\Listings\Components\PartyListingPlateEntry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Init\Parties\Listing\Database\Seeders\RootSeeder;
use Init\Parties\Listing\Filament\RootPlugin;
use Init\Parties\Listing\Models\PartyListing;
use Init\Parties\Models\Party;
use Init\Parties\Models\PartyAddress;
use Init\Parties\Models\PartyContact;
use Init\Reaction\Models\Reaction;
use Init\View\Models\View;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        /*
         * This class is a Package Service Provider
         *
         * More info: https://github.com/spatie/laravel-package-tools
         */
        $package
            ->name('parties-listing')
            ->hasConfigFile()
            ->hasViews()
            ->hasMigration('create_parties_listing_table');
    }

    public function packageRegistered(): void
    {
        SeederRegistry::registerIfNotExists('init/parties-listing', [
            RootSeeder::class,
        ]);

        FilamentPluginRegistry::registerPlugin(new RootPlugin());

        PartyFilamentExtRegistry::registerFormComponent(PartyListingPlateEntry::make());
        PartyContactFilamentExtRegistry::registerFormComponent(PartyContactListingPlateEntry::make());
        PartyAddressFilamentExtRegistry::registerFormComponent(PartyAddressListingPlateEntry::make());
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        Route::prefix('api')
            ->middleware('api')
            ->group(__DIR__ . '/../routes/api.php');

        $this->setupPartyModels();
    }

    public function setupPartyModels()
    {
        Party::resolveRelationUsing('listings', function (Party $party) {
            return $party->hasMany(PartyListing::class, 'party_id', 'id');
        });

        Party::resolveRelationUsing('listing', function (Party $party) {
            return $party->morphOne(PartyListing::class, 'subject');
        });

        PartyAddress::resolveRelationUsing('listing', function (PartyAddress $party) {
            return $party->morphOne(PartyListing::class, 'subject');
        });

        PartyContact::resolveRelationUsing('listing', function (PartyContact $party) {
            return $party->morphOne(PartyListing::class, 'subject');
        });

        PartyListing::resolveRelationUsing('comments', function (PartyListing $listing) {
            return $listing->morphMany(Comment::class, 'subject');
        });

        PartyListing::resolveRelationUsing('publishedComments', function (PartyListing $listing) {
            return $listing->morphMany(Comment::class, 'subject')
                ->publiclyVisible();
        });

        PartyListing::resolveRelationUsing('commentRating', function (PartyListing $listing) {
            return $listing->morphOne(CommentRating::class, 'subject');
        });

        PartyListing::resolveRelationUsing('reactions', function (PartyListing $listing) {
            return $listing->morphMany(Reaction::class, 'subject');
        });

        PartyListing::resolveRelationUsing('views', function (PartyListing $listing) {
            return $listing->morphMany(View::class, 'subject');
        });
    }
}
