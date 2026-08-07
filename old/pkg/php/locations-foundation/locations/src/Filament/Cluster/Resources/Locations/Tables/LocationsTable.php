<?php

namespace Init\Locations\Filament\Cluster\Resources\Locations\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class LocationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Название')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Тип')
                    ->badge()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('country.name')
                    ->label('Страна')
                    ->sortable(),
                TextColumn::make('parent.name')
                    ->label('Родитель')
                    ->toggleable(),
                TextColumn::make('source')
                    ->label('Источник')
                    ->badge()
                    ->sortable(),
                TextColumn::make('admin_level')
                    ->label('Level')
                    ->sortable(),
                TextColumn::make('place_type')
                    ->label('Place')
                    ->toggleable(),
                IconColumn::make('is_searchable')
                    ->label('Поиск')
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label('Активна')
                    ->boolean(),
                TextColumn::make('updated_at')
                    ->label('Обновлено')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('country')
                    ->label('Страна')
                    ->relationship('country', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('type')
                    ->label('Тип')
                    ->options(fn () => \Init\Locations\Models\Location::query()->orderBy('type')->pluck('type', 'type')->all()),
                SelectFilter::make('source')
                    ->label('Источник')
                    ->options(fn () => \Init\Locations\Models\Location::query()->orderBy('source')->pluck('source', 'source')->all()),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
