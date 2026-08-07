<?php

namespace Init\Review;

use Init\Core\Database\SeederRegistry;
use Init\Core\Filament\FilamentPluginRegistry;
use Init\Review\Database\Seeders\RootSeeder;
use Init\Review\Filament\RootPlugin;
use Init\Review\Models\Review;
use Init\Review\Observers\ReviewObserver;
use Init\Review\Support\ReviewSubjectRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('review')
            ->hasConfigFile()
            ->hasMigrations([
                '0001_01_01_000000_create_review_reviews_table',
                '0001_01_01_000001_create_review_review_ratings_table',
            ]);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(ReviewSubjectRegistry::class);

        if (! $this->app->environment('production')) {
            SeederRegistry::registerIfNotExists('init/review', [
                RootSeeder::class,
            ]);
        }

        FilamentPluginRegistry::registerPlugin(RootPlugin::make());
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        Review::observe(ReviewObserver::class);
    }
}
