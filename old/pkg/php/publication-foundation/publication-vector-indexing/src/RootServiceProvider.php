<?php

namespace Init\PublicationVectorIndexing;

use Init\Photon\VersionedState\Async\AsyncProjectorRegistry;
use Init\Photon\VersionedState\Async\ReadBarrierRegistry;
use Init\PublicationVectorIndexing\Indexes\PublicationVectorIndex;
use Init\PublicationVectorIndexing\Projectors\PublicationSearchProjector;
use Init\PublicationVectorIndexing\ReadBarriers\PublicationSearchReadBarrier;
use Init\PublicationVectorIndexing\Support\PublicationVectorIndexingConfig;
use Init\VectorIndexing\Registry\VectorIndexRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('publication-vector-indexing')
            ->hasConfigFile()
            ->hasMigration('create_publication_search_documents_table');
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(
            PublicationVectorIndexingConfig::class,
            static fn (): PublicationVectorIndexingConfig => new PublicationVectorIndexingConfig(),
        );
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->app
            ->make(VectorIndexRegistry::class)
            ->register($this->app->make(PublicationVectorIndex::class));

        $this->app
            ->make(AsyncProjectorRegistry::class)
            ->register($this->app->make(PublicationSearchProjector::class));

        $this->app
            ->make(ReadBarrierRegistry::class)
            ->register($this->app->make(PublicationSearchReadBarrier::class));
    }
}
