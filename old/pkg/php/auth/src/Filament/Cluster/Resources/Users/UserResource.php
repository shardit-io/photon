<?php

namespace Init\Auth\Filament\Cluster\Resources\Users;

use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

use Init\Auth\Filament\Cluster\CoreCluster;
use Init\Auth\Filament\Cluster\Resources\Users\Pages\CreateUser;
use Init\Auth\Filament\Cluster\Resources\Users\Pages\EditUser;
use Init\Auth\Filament\Cluster\Resources\Users\Pages\ListUsers;
use Init\Auth\Filament\Cluster\Resources\Users\Schemas\UserForm;
use Init\Auth\Filament\Cluster\Resources\Users\Tables\UsersTable;
use Init\Auth\Models\User;
use Init\Core\Filament\Resource;

class UserResource extends Resource
{
    protected static int $defaultNavigationSort = 1;

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $cluster = CoreCluster::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Пользователи';

    protected static ?string $modelLabel = 'пользователь';

    protected static ?string $pluralModelLabel = 'пользователи';

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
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
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
