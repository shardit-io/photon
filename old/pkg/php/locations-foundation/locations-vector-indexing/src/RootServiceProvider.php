<?php

namespace Init\LocationsVectorIndexing;

use Init\Locations\Models\Location;
use Init\Locations\Models\LocationCountry;
use Init\LocationsVectorIndexing\Indexes\LocationCountryVectorIndex;
use Init\LocationsVectorIndexing\Indexes\LocationVectorIndex;
use Init\LocationsVectorIndexing\Observers\LocationCountryObserver;
use Init\LocationsVectorIndexing\Observers\LocationObserver;
use Init\LocationsVectorIndexing\Support\LocationsVectorIndexingConfig;
use Init\VectorIndexing\Registry\VectorIndexRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('locations-vector-indexing')
            ->hasConfigFile();
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(
            LocationsVectorIndexingConfig::class,
            static fn (): LocationsVectorIndexingConfig => new LocationsVectorIndexingConfig(),
        );
    }

    public function packageBooted(): void
    {
        $registry = $this->app->make(VectorIndexRegistry::class);
        $registry->register($this->app->make(LocationVectorIndex::class));
        $registry->register($this->app->make(LocationCountryVectorIndex::class));

        Location::observe(LocationObserver::class);
        LocationCountry::observe(LocationCountryObserver::class);
    }
}
