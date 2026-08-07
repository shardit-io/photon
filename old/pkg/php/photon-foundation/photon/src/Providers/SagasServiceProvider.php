<?php

declare(strict_types=1);

namespace Init\Photon\Providers;

use Illuminate\Support\ServiceProvider;
use Init\Photon\Filament\Sagas\SagaFilamentAccess;
use Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter;
use Init\Photon\VersionedState\Sagas\SagaLifecycleStore;
use Init\Photon\VersionedState\Sagas\SagaRegistry;
use Init\Photon\VersionedState\StoredEventHydrator;
use Init\Photon\VersionedState\Temporal\WorkflowClient;

/**
 * Generic saga primitives (SagaRegistry, SagaLifecycleStore,
 * PersistedEventSagaStarter, SagaFilamentAccess).
 *
 * Commerce-specific saga bindings (PaymentGateway / OrderEmailSender /
 * OrderWebhookSender) and saga event-type registrations live in the
 * commerce-order package (Init\Commerce\Order\RootServiceProvider).
 */
class SagasServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SagaRegistry::class);
        $this->app->singleton(SagaLifecycleStore::class);
        $this->app->singleton(PersistedEventSagaStarter::class, function ($app) {
            return new PersistedEventSagaStarter(
                $app->make('db')->connection(),
                $app->make(SagaRegistry::class),
                $app->make(WorkflowClient::class),
                $app->make(SagaLifecycleStore::class),
                $app->make(StoredEventHydrator::class),
            );
        });
        $this->app->singleton(SagaFilamentAccess::class);
    }

    public function boot(): void
    {
        // No commerce-specific event registrations here; see commerce-order package.
    }
}
