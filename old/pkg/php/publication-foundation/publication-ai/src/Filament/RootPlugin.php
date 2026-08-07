<?php

namespace Init\PublicationAi\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Init\PublicationAi\Filament\Pages\PublicationAiWorkspace;

class RootPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'init-publication-ai';
    }

    public function register(Panel $panel): void
    {
        $panel->pages([
            PublicationAiWorkspace::class,
        ]);
    }

    public function boot(Panel $panel): void
    {
    }
}
