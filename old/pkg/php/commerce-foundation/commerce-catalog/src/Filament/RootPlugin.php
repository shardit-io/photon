<?php

namespace Init\Commerce\Catalog\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;

class RootPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'init-commerce-catalog';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->discoverClusters(
                in: __DIR__ . '/Cluster',
                for: 'Init\\Commerce\\Catalog\\Filament\\Cluster',
            )
            ->discoverResources(
                in: __DIR__ . '/Resources',
                for: 'Init\\Commerce\\Catalog\\Filament\\Resources',
            );
    }

    public function boot(Panel $panel): void
    {
    }
}
