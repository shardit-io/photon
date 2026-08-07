<?php

namespace Init\TaxonomyVectorIndexing;

use Init\Taxonomy\Models\TaxonomyTerm;
use Init\TaxonomyVectorIndexing\Indexes\TaxonomyTermVectorIndex;
use Init\TaxonomyVectorIndexing\Observers\TaxonomyTermObserver;
use Init\TaxonomyVectorIndexing\Support\TaxonomyVectorIndexingConfig;
use Init\VectorIndexing\Registry\VectorIndexRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('taxonomy-vector-indexing')
            ->hasConfigFile();
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(
            TaxonomyVectorIndexingConfig::class,
            static fn (): TaxonomyVectorIndexingConfig => new TaxonomyVectorIndexingConfig(),
        );
    }

    public function packageBooted(): void
    {
        $this->app
            ->make(VectorIndexRegistry::class)
            ->register($this->app->make(TaxonomyTermVectorIndex::class));

        TaxonomyTerm::observe(TaxonomyTermObserver::class);
    }
}
