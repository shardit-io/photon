<?php

namespace Init\VectorIndexing;

use Illuminate\Console\Scheduling\Schedule;
use Init\VectorIndexing\Commands\CreateVectorIndexCollectionsCommand;
use Init\VectorIndexing\Commands\DispatchVectorIndexSyncCommand;
use Init\VectorIndexing\Commands\ReindexVectorIndexesCommand;
use Init\VectorIndexing\Registry\VectorIndexRegistry;
use Init\VectorIndexing\Support\VectorIndexingConfig;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('vector-indexing')
            ->hasConfigFile()
            ->hasMigration('create_vector_indexing_tables')
            ->hasCommands([
                DispatchVectorIndexSyncCommand::class,
                ReindexVectorIndexesCommand::class,
                CreateVectorIndexCollectionsCommand::class,
            ]);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(
            VectorIndexingConfig::class,
            static fn (): VectorIndexingConfig => new VectorIndexingConfig(),
        );

        $this->app->singleton(VectorIndexRegistry::class);
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            if (! $this->app->make(VectorIndexingConfig::class)->scheduleEnabled()) {
                return;
            }

            $schedule
                ->command(DispatchVectorIndexSyncCommand::NAME)
                ->everyMinute()
                ->withoutOverlapping();
        });
    }
}
