<?php

namespace Init\Parties\Membership\Filament;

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
        return 'init-parties-membership';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->discoverClusters(
                in: __DIR__ . '/Cluster',
                for: 'Init\\Parties\\Membership\\Filament\\Cluster',
            )
            ->discoverResources(
                in: __DIR__ . '/Resources',
                for: 'Init\\Parties\\Membership\\Filament\\Resources',
            );
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
