<?php

namespace Init\Skeleton;

use Illuminate\Support\Facades\Route;
use Init\Core\Database\SeederRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Init\Skeleton\Database\Seeders\RootSeeder;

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
            ->name('skeleton')
            ->hasConfigFile()
            ->hasMigration('create_skeleton_table');
    }

    public function packageRegistered(): void
    {
        SeederRegistry::registerIfNotExists('php-pkg-skeleton', [
            RootSeeder::class,
        ]);
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        Route::prefix('api')
            ->middleware('api')
            ->group(__DIR__ . '/../routes/api.php');
    }
}
