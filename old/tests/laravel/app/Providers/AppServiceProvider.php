<?php

namespace App\Providers;

use App\Photon\Releases\MailReleasePublishFailureNotifier;
use Illuminate\Support\ServiceProvider;
use Init\Photon\VersionedState\Releases\ReleasePublishFailureNotifier;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ReleasePublishFailureNotifier::class, MailReleasePublishFailureNotifier::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
