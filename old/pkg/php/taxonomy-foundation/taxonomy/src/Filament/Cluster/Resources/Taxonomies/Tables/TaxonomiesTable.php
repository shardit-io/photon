<?php

namespace Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TaxonomiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Код')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Название')
                    ->searchable(query: fn (Builder $query, string $search): Builder => static::applyTranslationSearch($query, $search))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByTranslation('name', $direction)),
                TextColumn::make('terms_count')
                    ->label('Количество терминов')
                    ->counts('terms'),
                TextColumn::make('description')
                    ->label('Описание')
                    ->limit(50)
                    ->searchable(query: fn (Builder $query, string $search): Builder => static::applyDescriptionSearch($query, $search)),
                TextColumn::make('created_at')
                    ->label('Создано')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Обновлено')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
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

    protected static function applyTranslationSearch(Builder $query, string $search): Builder
    {
        $like = '%' . $search . '%';

        return $query->where(function (Builder $builder) use ($like): void {
            $builder
                ->whereTranslationLike('name', $like)
                ->orWhereTranslationLike('description', $like);
        });
    }

    protected static function applyDescriptionSearch(Builder $query, string $search): Builder
    {
        return $query->whereTranslationLike('description', '%' . $search . '%');
    }
}
