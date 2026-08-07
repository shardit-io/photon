<?php

namespace Init\Publication\Filament\Cluster\Resources\PublicationCategories\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Taxonomy\Models\TaxonomyTerm;

class PublicationCategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('_lft')
            ->columns([
                TextColumn::make('entity')
                    ->label('Сущность')
                    ->state(fn (TaxonomyTerm $record): string => PublicationEntityRegistry::labelByTaxonomyCode($record->taxonomy?->code)),
                TextColumn::make('name')
                    ->label('Название')
                    ->formatStateUsing(fn (TaxonomyTerm $record): string => $record->ancestors->sortBy('_lft')->pluck('name')->push($record->name)->implode(' / '))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('Слаг')
                    ->searchable(),
                TextColumn::make('sort_order')
                    ->label('Порядок')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Создано')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
