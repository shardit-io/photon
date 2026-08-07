<?php

namespace Init\Publication\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Init\Publication\Filament\Cluster\Resources\Publications\GeneratedPublicationResourceRegistry;

class RootPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'init-publication';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->resources(GeneratedPublicationResourceRegistry::resources())
            ->discoverClusters(
                in: __DIR__ . '/Cluster',
                for: 'Init\\Publication\\Filament\\Cluster',
            );
    }

    public function boot(Panel $panel): void
    {
    }
}
