<?php

namespace Init\Auth\Filament\Cluster\Resources\Roles;

use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Init\Auth\Filament\Cluster\CoreCluster;
use Init\Auth\Filament\Cluster\Resources\Roles\Pages\CreateRole;
use Init\Auth\Filament\Cluster\Resources\Roles\Pages\EditRole;
use Init\Auth\Filament\Cluster\Resources\Roles\Pages\ListRoles;
use Init\Auth\Filament\Cluster\Resources\Roles\Schemas\RoleForm;
use Init\Auth\Filament\Cluster\Resources\Roles\Tables\RolesTable;
use Init\Auth\Models\Role;
use Init\Core\Filament\Resource;

class RoleResource extends Resource
{
    protected static int $defaultNavigationSort = 2;

    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $cluster = CoreCluster::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Роли';

    protected static ?string $modelLabel = 'роль';

    protected static ?string $pluralModelLabel = 'роли';

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function form(Schema $schema): Schema
    {
        return RoleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RolesTable::configure($table);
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
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
