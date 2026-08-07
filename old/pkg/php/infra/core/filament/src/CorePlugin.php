<?php

namespace Init\Core\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Assets\Css;

class CorePlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'init-core-filament';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->assets([
                Css::make('core-theme', __DIR__ . '/../resources/css/filament/admin/theme.css'),
            ], 'init-core');
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
