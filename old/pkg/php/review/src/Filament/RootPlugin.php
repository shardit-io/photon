<?php

namespace Init\Review\Filament;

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
        return 'init-review';
    }

    public function register(Panel $panel): void
    {
        $panel->discoverResources(
            in: __DIR__ . '/Resources',
            for: 'Init\\Review\\Filament\\Resources',
        );
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
