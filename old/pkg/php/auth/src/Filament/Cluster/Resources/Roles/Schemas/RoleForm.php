<?php

namespace Init\Auth\Filament\Cluster\Resources\Roles\Schemas;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('label')
                    ->label('Название'),
                TextInput::make('name')
                    ->label('Ярлык')
                    ->required(),
                TextInput::make('guard_name')
                    ->label('Guard Name')
                    ->default('web')
                    ->required(),
                CheckboxList::make('permissions')
                    ->label('Разрешения')
                    ->relationship('permissions', 'name')
                    ->columns(2)
                    ->searchable()
                    ->bulkToggleable(),
            ]);
    }
}
