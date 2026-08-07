<?php

namespace Init\Auth\Filament\Cluster\Resources\Permissions;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Init\Auth\Filament\Cluster\CoreCluster;
use Init\Auth\Filament\Cluster\Resources\Permissions\Pages\ListPermissions;
use Init\Auth\Filament\Cluster\Resources\Permissions\Tables\PermissionsTable;
use Init\Auth\Models\Permission;
use Init\Core\Filament\Resource;

class PermissionResource extends Resource
{
    protected static int $defaultNavigationSort = 3;
    protected static ?string $model = Permission::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $cluster = CoreCluster::class;

    public static function getModelLabel(): string
    {
        return 'Разрешение';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Разрешения';
    }

    public static function getNavigationLabel(): string
    {
        return 'Разрешения';
    }

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function table(Table $table): Table
    {
        return PermissionsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPermissions::route('/'),
        ];
    }
}
