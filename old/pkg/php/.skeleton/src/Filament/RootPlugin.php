<?php

namespace Init\Skeleton\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Init\Skeleton\Filament\Clusters\Core\Resources\Permissions\PermissionResource;
use Init\Skeleton\Filament\Clusters\Core\Resources\Roles\RoleResource;
use Init\Skeleton\Filament\Clusters\Core\Resources\Users\UserResource;

class RootPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'init-skeleton';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->discoverClusters(
                in: __DIR__ . '/Clusters',
                for: 'Init\\Skeleton\\App\\Filament\\Clusters',
            );
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
