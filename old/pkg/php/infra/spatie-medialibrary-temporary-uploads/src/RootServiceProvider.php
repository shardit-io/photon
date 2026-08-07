<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads;

use Illuminate\Support\Facades\Route;
use Init\Spatie\MediaLibrary\TemporaryUploads\Actions\ConsumeTemporaryUploadAction;
use Init\Spatie\MediaLibrary\TemporaryUploads\Authorization\AllowAllTemporaryUploadAuthorizer;
use Init\Spatie\MediaLibrary\TemporaryUploads\Commands\PruneTemporaryUploadsCommand;
use Init\Spatie\MediaLibrary\TemporaryUploads\Contracts\TemporaryUploadAuthorizer;
use Init\Spatie\MediaLibrary\TemporaryUploads\Contracts\TemporaryUploadConsumer;
use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;
use Init\Spatie\MediaLibrary\TemporaryUploads\Support\TemporaryUploadPathGenerator;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('spatie-medialibrary-temporary-uploads')
            ->hasConfigFile('spatie-medialibrary-temporary-uploads')
            ->hasCommand(PruneTemporaryUploadsCommand::class);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(TemporaryUploadAuthorizer::class, function () {
            $authorizerClass = config(
                'spatie-medialibrary-temporary-uploads.authorizer',
                AllowAllTemporaryUploadAuthorizer::class,
            );

            return $this->app->make($authorizerClass);
        });
        $this->app->singleton(TemporaryUploadConsumer::class, ConsumeTemporaryUploadAction::class);

        config()->set('media-library.custom_path_generators', [
            ...(array) config('media-library.custom_path_generators', []),
            TemporaryUpload::class => TemporaryUploadPathGenerator::class,
        ]);
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        Route::prefix((string) config('spatie-medialibrary-temporary-uploads.route_prefix', 'api/temporary-uploads/v1'))
            ->middleware((array) config('spatie-medialibrary-temporary-uploads.middleware', ['api', 'auth:sanctum']))
            ->group(__DIR__ . '/../routes/api.php');
    }
}
