<?php

namespace Init\Locations\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;

class LocationsPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'init-locations';
    }

    public function register(Panel $panel): void
    {
        $panel->discoverClusters(
            in: __DIR__ . '/Cluster',
            for: 'Init\\Locations\\Filament\\Cluster',
        );
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
