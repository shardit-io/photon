<?php

namespace Init\Taxonomy\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;

class TaxonomyPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'init-taxonomy';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->discoverResources(
                in: __DIR__ . '/Resources',
                for: 'Init\Taxonomy\Filament\Resources',
            )
            ->discoverClusters(
                in: __DIR__ . '/Cluster',
                for: 'Init\Taxonomy\Filament\Cluster',
            );
        // ->resources([
        //     // UserResource::class,
        // ]);
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
