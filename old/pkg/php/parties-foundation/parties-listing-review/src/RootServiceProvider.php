<?php

namespace Init\Parties\Listing\Review;

use Init\Parties\Listing\Ext\PartyListingFilamentExtRegistry;
use Init\Parties\Listing\Models\PartyListing;
use Init\Parties\Listing\Review\Filament\Resources\Listings\Components\PartyListingReviewPlateEntry;
use Init\Parties\Listing\Review\Filament\Resources\Listings\RelationManagers\PartyListingReviewsRelationManager;
use Init\Review\Models\Review;
use Init\Review\Models\ReviewRating;
use Init\Review\Support\ReviewSubjectRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('parties-listing-review')
            ->hasViews();
    }

    public function packageRegistered(): void
    {
        PartyListingFilamentExtRegistry::registerFormComponent(
            PartyListingReviewPlateEntry::make(),
        );

        PartyListingFilamentExtRegistry::registerRelationManager(
            PartyListingReviewsRelationManager::class,
        );
    }

    public function packageBooted(): void
    {
        app(ReviewSubjectRegistry::class)->register(
            PartyListing::class,
            'Объявление',
            'display_name',
        );

        PartyListing::resolveRelationUsing('reviews', function (PartyListing $listing) {
            return $listing->morphMany(Review::class, 'subject');
        });

        PartyListing::resolveRelationUsing('publishedReviews', function (PartyListing $listing) {
            return $listing->morphMany(Review::class, 'subject')
                ->publiclyVisible();
        });

        PartyListing::resolveRelationUsing('rating', function (PartyListing $listing) {
            return $listing->morphOne(ReviewRating::class, 'subject');
        });
    }
}
