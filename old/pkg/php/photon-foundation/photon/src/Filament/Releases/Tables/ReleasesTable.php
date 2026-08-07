<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Releases\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Init\Photon\VersionedState\Releases\ReleaseView;

final class ReleasesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('dependencies_count')
                    ->label('Dependencies')
                    ->state(static fn (ReleaseView $record): int => (int) ($record->dependencies_count ?? 0))
                    ->badge(),
                TextColumn::make('aggregate_version')
                    ->label('Version')
                    ->badge()
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('Updated')
                    ->since()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([]);
    }
}
