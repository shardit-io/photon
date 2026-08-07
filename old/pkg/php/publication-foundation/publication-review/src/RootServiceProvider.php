<?php

namespace Init\PublicationReview;

use Init\Publication\Ext\PublicationFilamentExtRegistry;
use Init\Publication\Models\Publication;
use Init\PublicationReview\Filament\Resources\Publications\Components\PublicationReviewPlateEntry;
use Init\PublicationReview\Filament\Resources\Publications\RelationManagers\PublicationReviewsRelationManager;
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
            ->name('publication-review')
            ->hasViews();
    }

    public function packageRegistered(): void
    {
        PublicationFilamentExtRegistry::registerFormComponent(
            PublicationReviewPlateEntry::make(),
        );

        PublicationFilamentExtRegistry::registerRelationManager(
            PublicationReviewsRelationManager::class,
        );
    }

    public function packageBooted(): void
    {
        app(ReviewSubjectRegistry::class)->register(
            Publication::class,
            'Публикация',
            'title',
        );

        Publication::resolveRelationUsing('reviews', function (Publication $publication) {
            return $publication->morphMany(Review::class, 'subject');
        });

        Publication::resolveRelationUsing('publishedReviews', function (Publication $publication) {
            return $publication->morphMany(Review::class, 'subject')
                ->publiclyVisible();
        });

        Publication::resolveRelationUsing('rating', function (Publication $publication) {
            return $publication->morphOne(ReviewRating::class, 'subject');
        });
    }
}
