<?php

namespace Init\Seo\Filament;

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
        return 'init-seo';
    }

    public function register(Panel $panel): void
    {
        $panel->discoverClusters(
            in: __DIR__ . '/Cluster',
            for: 'Init\\Seo\\Filament\\Cluster',
        );
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
