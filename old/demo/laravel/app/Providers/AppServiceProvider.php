<?php

namespace App\Providers;

use App\Domain\Profiles\Events\WebsiteProfileWasBranched;
use App\Domain\Profiles\Projectors\WebsiteProfileBranchProjector;
use App\Photon\Releases\MailReleasePublishFailureNotifier;
use Illuminate\Support\ServiceProvider;
use Init\Photon\Profile\Events\ProfileWasBranched;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\Releases\ReleasePublishFailureNotifier;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ReleasePublishFailureNotifier::class, MailReleasePublishFailureNotifier::class);
        $this->app->singleton(WebsiteProfileBranchProjector::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(
        EventTypeRegistry $eventTypes,
        ProjectorRegistry $projectors,
        WebsiteProfileBranchProjector $websiteProfileBranchProjector,
    ): void
    {
        $eventTypes->register(ProfileWasBranched::class, WebsiteProfileWasBranched::class);
        $projectors->register($websiteProfileBranchProjector);
    }
}
