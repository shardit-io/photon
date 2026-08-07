<?php

namespace Init\Commerce\Catalog;

use Illuminate\Support\Facades\Route;
use Init\Commerce\Catalog\Aggregates\Product;
use Init\Commerce\Catalog\Authorization\CatalogMutationGuard;
use Init\Commerce\Catalog\Commands\AdjustProductInventory;
use Init\Commerce\Catalog\Commands\CorrectProductEvent;
use Init\Commerce\Catalog\Commands\CreateProduct;
use Init\Commerce\Catalog\Commands\PublishProduct;
use Init\Commerce\Catalog\Commands\SaveProductDraft;
use Init\Commerce\Catalog\Console\ImportLegacyProductsCommand;
use Init\Commerce\Catalog\Database\Seeders\RootSeeder;
use Init\Commerce\Catalog\Events\InventoryAdjusted;
use Init\Commerce\Catalog\Events\PriceChanged;
use Init\Commerce\Catalog\Events\ProductCorrected;
use Init\Commerce\Catalog\Events\ProductCreated;
use Init\Commerce\Catalog\Events\ProductDraftSaved;
use Init\Commerce\Catalog\Events\ProductLegacyImported;
use Init\Commerce\Catalog\Events\ProductPublished;
use Init\Commerce\Catalog\Events\StatusChanged;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\CatalogItemResource;
use Init\Commerce\Catalog\Filament\RootPlugin;
use Init\Commerce\Catalog\Handlers\AdjustProductInventoryHandler;
use Init\Commerce\Catalog\Handlers\CorrectProductEventHandler;
use Init\Commerce\Catalog\Handlers\CreateProductHandler;
use Init\Commerce\Catalog\Handlers\PublishProductHandler;
use Init\Commerce\Catalog\Handlers\SaveProductDraftHandler;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Catalog\Projectors\CatalogItemProjector;
use Init\Commerce\Catalog\Releases\ProductReleasePreviewDriver;
use Init\Commerce\Catalog\Releases\ProductReleasePublishDriver;
use Init\Commerce\Catalog\Support\ProductAggregateHydrator;
use Init\Commerce\Catalog\Support\ProductEventQuery;
use Init\Commerce\Catalog\Support\ProductPriceResolver;
use Init\Core\Database\SeederRegistry;
use Init\Core\Filament\FilamentPluginRegistry;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\References\ProjectionModelRegistry;
use Init\Photon\VersionedState\ReleasePreviewDefinition;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistration;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('commerce_catalog')
            ->hasConfigFile()
            ->hasCommand(ImportLegacyProductsCommand::class);
    }

    public function packageRegistered(): void
    {
        if (! $this->app->environment('production')) {
            SeederRegistry::registerIfNotExists('init/commerce-catalog', [
                RootSeeder::class,
            ]);
        }

        FilamentPluginRegistry::registerPlugin(RootPlugin::make());

        if (! class_exists(\Init\Commerce\Filament\ProductResource::class, false)) {
            class_alias(CatalogItemResource::class, \Init\Commerce\Filament\ProductResource::class);
        }

        if (class_exists(CommandBus::class)) {
            $this->app->bind(CatalogMutationGuard::class);
            $this->app->singleton(ProductPriceResolver::class);
            $this->app->singleton(ProductAggregateHydrator::class);
            $this->app->singleton(ProductEventQuery::class);
            $this->app->singleton(CatalogItemProjector::class);
        }

        if (class_exists(\Init\Documentation\Support\DocumentationRegistry::class)) {
            \Init\Documentation\Support\DocumentationRegistry::registerPath(
                package: 'init/commerce-catalog',
                slug: 'commerce/catalog',
                title: 'Commerce Catalog',
                path: dirname(__DIR__) . '/README.md',
                group: 'Commerce Foundation',
                sort: 10,
                summary: 'Products, services, public pricing and pricing rule orchestration.',
            );
        }
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->registerVersionedState();

        Route::prefix('api/commerce')
            ->middleware('api')
            ->group(__DIR__ . '/../routes/api.php');
    }

    private function registerVersionedState(): void
    {
        if (! class_exists(CommandBus::class)) {
            return;
        }

        $eventTypes = $this->app->make(EventTypeRegistry::class);
        $eventTypes->register(ProductLegacyImported::class);
        $eventTypes->register(ProductCreated::class);
        $eventTypes->register(ProductDraftSaved::class);
        $eventTypes->register(ProductPublished::class);
        $eventTypes->register(ProductCorrected::class);
        $eventTypes->register(PriceChanged::class);
        $eventTypes->register(StatusChanged::class);
        $eventTypes->register(InventoryAdjusted::class);

        $commandBus = $this->app->make(CommandBus::class);
        $commandBus->register(CreateProduct::class, CreateProductHandler::class);
        $commandBus->register(SaveProductDraft::class, SaveProductDraftHandler::class);
        $commandBus->register(PublishProduct::class, PublishProductHandler::class);
        $commandBus->register(CorrectProductEvent::class, CorrectProductEventHandler::class);
        $commandBus->register(AdjustProductInventory::class, AdjustProductInventoryHandler::class);

        $this->app->make(ProjectorRegistry::class)->register(
            $this->app->make(CatalogItemProjector::class),
        );

        $this->app->make(AggregateRegistry::class)->register(
            Product::TYPE,
            Product::class,
        );

        $this->app->make(ProjectionModelRegistry::class)->register(
            Product::TYPE,
            CatalogItem::class,
        );

        $this->app->make(DraftAwareProjectionRegistry::class)->register(
            new DraftAwareProjectionRegistration(
                aggregateType: Product::TYPE,
                projectionClass: CatalogItem::class,
                table: 'commerce_catalog_items',
                releasePreview: new ReleasePreviewDefinition(
                    aggregateType: Product::TYPE,
                    payloadColumn: 'release_payload',
                    aggregateVersionColumn: 'release_aggregate_version',
                    driverClass: ProductReleasePreviewDriver::class,
                ),
                releasePublishDriver: ProductReleasePublishDriver::class,
            ),
        );
    }
}
