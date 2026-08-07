<?php

namespace Init\Comment;

use Init\Comment\Models\Comment;
use Init\Comment\Observers\CommentObserver;
use Init\Comment\Services\CommentRatingAggregator;
use Init\Comment\Services\CommentTreeBuilder;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('comment')
            ->hasConfigFile()
            ->hasMigrations([
                '0001_01_01_000000_create_comments_table',
                '0001_01_01_000001_create_comment_ratings_table',
            ]);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(CommentTreeBuilder::class);
        $this->app->singleton(CommentRatingAggregator::class);
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        Comment::observe(CommentObserver::class);
    }
}
