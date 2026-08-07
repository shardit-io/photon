<?php

namespace Init\Commerce\Order;

use Illuminate\Support\Facades\Route;
use Init\Commerce\Order\Database\Seeders\RootSeeder;
use Init\Commerce\Order\Filament\RootPlugin;
use Init\Commerce\Order\Sagas\EmailSaga;
use Init\Commerce\Order\Sagas\Events\EmailSent;
use Init\Commerce\Order\Sagas\Events\PaymentCharged;
use Init\Commerce\Order\Sagas\Events\PaymentChargeFailed;
use Init\Commerce\Order\Sagas\Events\PaymentRefunded;
use Init\Commerce\Order\Sagas\Events\WebhookDeadLettered;
use Init\Commerce\Order\Sagas\Events\WebhookDelivered;
use Init\Commerce\Order\Sagas\LaravelOrderEmailSender;
use Init\Commerce\Order\Sagas\LaravelOrderWebhookSender;
use Init\Commerce\Order\Sagas\OrderEmailSender;
use Init\Commerce\Order\Sagas\OrderWebhookSender;
use Init\Commerce\Order\Sagas\PaymentGateway;
use Init\Commerce\Order\Sagas\PaymentSaga;
use Init\Commerce\Order\Sagas\SimulatedPaymentGateway;
use Init\Commerce\Order\Sagas\WebhookSaga;
use Init\Core\Database\SeederRegistry;
use Init\Core\Filament\FilamentPluginRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('commerce_order')
            ->hasConfigFile(['commerce_order', 'commerce']);
    }

    public function packageRegistered(): void
    {
        if (! $this->app->environment('production')) {
            SeederRegistry::registerIfNotExists('init/commerce-order', [
                RootSeeder::class,
            ]);
        }

        if (config('commerce_order.filament.enabled', true)) {
            FilamentPluginRegistry::registerPlugin(
                RootPlugin::make(),
                config('commerce_order.filament.panel', 'admin'),
            );
        }

        if (class_exists(\Init\Documentation\Support\DocumentationRegistry::class)) {
            \Init\Documentation\Support\DocumentationRegistry::registerPath(
                package: 'init/commerce-order',
                slug: 'commerce/order',
                title: 'Commerce Order',
                path: dirname(__DIR__) . '/README.md',
                group: 'Commerce Foundation',
                sort: 40,
                summary: 'Checkout, immutable order snapshots and reserve-first ordering flow.',
            );
        }

        $this->app->singleton(PaymentGateway::class, SimulatedPaymentGateway::class);
        $this->app->singleton(OrderEmailSender::class, LaravelOrderEmailSender::class);
        $this->app->singleton(OrderWebhookSender::class, LaravelOrderWebhookSender::class);

        $this->app->booted(function (): void {
            if (
                class_exists(\Init\Photon\VersionedState\EventTypeRegistry::class)
                && app()->bound(\Init\Photon\VersionedState\EventTypeRegistry::class)
            ) {
                $eventTypes = app(\Init\Photon\VersionedState\EventTypeRegistry::class);
                $eventTypes->register(\Init\Commerce\Order\Events\OrderPlaced::class);
                $eventTypes->register(PaymentCharged::class);
                $eventTypes->register(PaymentChargeFailed::class);
                $eventTypes->register(PaymentRefunded::class);
                $eventTypes->register(EmailSent::class);
                $eventTypes->register(WebhookDelivered::class);
                $eventTypes->register(WebhookDeadLettered::class);
            }

            if (
                class_exists(\Init\Photon\VersionedState\Sagas\SagaRegistry::class)
                && app()->bound(\Init\Photon\VersionedState\Sagas\SagaRegistry::class)
            ) {
                $registry = app(\Init\Photon\VersionedState\Sagas\SagaRegistry::class);
                $registry->register(PaymentSaga::class, \Init\Commerce\Order\Events\OrderPlaced::class);
                $registry->register(EmailSaga::class, \Init\Commerce\Order\Events\OrderPlaced::class);
                $registry->register(WebhookSaga::class, \Init\Commerce\Order\Events\OrderPlaced::class);
            }
        });
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        if (config('commerce_order.api.enabled', true)) {
            Route::prefix('api')
                ->middleware(config('commerce_order.api.middleware', ['api']))
                ->as(config('commerce_order.api.name_prefix', 'commerce.order.api.'))
                ->group(__DIR__ . '/../routes/api.php');
        }
    }
}
