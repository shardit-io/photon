<?php

namespace Init\Auth;

use Illuminate\Support\Facades\Route;
use Init\Auth\Commands\CreateAdminUserCommand;
use Init\Auth\Features\Authorized\Actions\LogoutAction;
use Init\Auth\Features\Authorized\Actions\LogoutAllAction;
use Init\Auth\Features\Authorized\Actions\MeAction;
use Init\Auth\Features\Credentials\Actions\LoginAction;
use Init\Auth\Features\Credentials\Actions\RegisterAction;
use Init\Auth\Features\Credentials\Actions\RestorePasswordAction;
use Init\Auth\Features\Credentials\Actions\RestoreSendAction;
use Init\Auth\Features\Google\Actions\CallbackAction as GoogleCallbackAction;
use Init\Auth\Features\Google\Actions\RedirectAction as GoogleRedirectAction;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Init\Auth\Database\Seeders\RootSeeder;
use Init\Auth\Filament\RootPlugin;
use Init\Auth\Helpers\AuthHelper;
use Init\Auth\Services\AuthFeatureManager;
use Init\Core\Database\SeederRegistry;
use Init\Core\Filament\FilamentPluginRegistry;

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
            ->name('init-auth')
            ->hasAssets()
            ->hasConfigFile('init-auth')
            ->hasViews()
            ->hasMigration('create_auth_table')
            ->hasCommand(CreateAdminUserCommand::class);
    }

    public function packageRegistered(): void
    {
        $photonLocalizationManifest = config('init-auth.photon_localization_manifest', []);

        if (is_array($photonLocalizationManifest) && $photonLocalizationManifest !== []) {
            config()->set(
                'photon.localization_manifest',
                array_replace_recursive((array) config('photon.localization_manifest', []), $photonLocalizationManifest),
            );
        }

        SeederRegistry::registerIfNotExists('php-pkg-skeleton', [
            RootSeeder::class,
        ]);

        $panelsToRegister = config('init-auth.filament.register_in_panels', []);
        if (is_array($panelsToRegister)) {
            foreach ($panelsToRegister as $panel) {
                FilamentPluginRegistry::registerPlugin(new RootPlugin(), $panel);
            }
        }

        $this->app->singleton('auth.feature_manager', AuthFeatureManager::class);
        app()->singleton(LoginAction::class, AuthHelper::credentialsLoginActionClass());
        app()->singleton(RegisterAction::class, AuthHelper::credentialsRegisterActionClass());
        app()->singleton(RestoreSendAction::class, AuthHelper::credentialsRestoreSendActionClass());
        app()->singleton(RestorePasswordAction::class, AuthHelper::credentialsRestorePasswordActionClass());
        app()->singleton(GoogleRedirectAction::class, AuthHelper::googleRedirectActionClass());
        app()->singleton(GoogleCallbackAction::class, AuthHelper::googleCallbackActionClass());
        app()->singleton(MeAction::class, AuthHelper::authorizedMeActionClass());
        app()->singleton(LogoutAction::class, AuthHelper::authorizedLogoutActionClass());
        app()->singleton(LogoutAllAction::class, AuthHelper::authorizedLogoutAllActionClass());
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        Route::prefix('api')
            ->middleware('api')
            ->group(__DIR__ . '/../routes/api.php');

        if (app()->environment(['local', 'development', 'dev'])) {
            Route::middleware('web')
                ->group(__DIR__ . '/../routes/web.php');
        }
    }
}
