<?php

namespace Init\Auth\Filament;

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
        return 'init-auth';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->discoverClusters(
                in: __DIR__ . '/Cluster',
                for: 'Init\\Auth\\Filament\\Cluster',
            );
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
