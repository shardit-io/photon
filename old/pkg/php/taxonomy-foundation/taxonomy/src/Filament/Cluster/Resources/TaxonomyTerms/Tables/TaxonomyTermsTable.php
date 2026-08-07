<?php

namespace Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Models\TaxonomyTerm;

class TaxonomyTermsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Название')
                    ->formatStateUsing(fn (TaxonomyTerm $record): string => $record->ancestors->sortBy('_lft')->pluck('name')->push($record->name)->implode(' — '))
                    ->searchable(query: fn (Builder $query, string $search): Builder => static::applyTranslationSearch($query, $search))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByTranslation('name', $direction)),
                TextColumn::make('slug')
                    ->label('Слаг')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('description')
                    ->label('Описание')
                    ->limit(50)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereTranslationLike('description', '%' . $search . '%')),
                TextColumn::make('sort_order')
                    ->label('Порядок')
                    ->numeric()
                    ->sortable(),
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
                SelectFilter::make('taxonomy_id')
                    ->label('Таксономия')
                    ->options(fn (): array => Taxonomy::query()
                        ->withTranslation()
                        ->orderByTranslation('name')
                        ->get()
                        ->mapWithKeys(static fn (Taxonomy $taxonomy): array => [$taxonomy->id => $taxonomy->name])
                        ->all()),
            ], FiltersLayout::BeforeContent)
            ->recordActions([
                EditAction::make(),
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
}
