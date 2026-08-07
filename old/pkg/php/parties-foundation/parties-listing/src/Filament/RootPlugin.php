<?php

namespace Init\Parties\Listing\Filament;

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
        return 'init-parties-listing';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->discoverClusters(
                in: __DIR__ . '/Cluster',
                for: 'Init\\Parties\\Listing\\Filament\\Cluster',
            )
            ->discoverResources(
                in: __DIR__ . '/Resources',
                for: 'Init\\Parties\\Listing\\Filament\\Resources',
            );
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
