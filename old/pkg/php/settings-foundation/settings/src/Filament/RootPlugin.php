<?php

namespace Init\Settings\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Init\Settings\Filament\SettingsResource;

class RootPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'init-settings';
    }

    public function register(Panel $panel): void
    {
        $panel->resources([
            SettingsResource::class,
        ]);
    }

    public function boot(Panel $panel): void
    {
    }
}
