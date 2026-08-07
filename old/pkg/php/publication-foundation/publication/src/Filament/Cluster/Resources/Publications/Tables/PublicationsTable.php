<?php

namespace Init\Publication\Filament\Cluster\Resources\Publications\Tables;

use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Init\Photon\Filament\Bulk\BulkActionDefinition;
use Init\Photon\Filament\Bulk\BulkActionDispatcher;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEntityRegistry;

class PublicationsTable
{
    /**
     * @param  array<int, BulkActionDefinition>  $bulkActionDefinitions
     */
    public static function configure(
        Table $table,
        bool $allowsMutations = false,
        array $bulkActionDefinitions = [],
    ): Table {
        $table = $table
            ->defaultSort('published_at', 'desc')
            ->columns([
                SpatieMediaLibraryImageColumn::make('preview_image')
                    ->label('Превью')
                    ->collection('preview_image')
                    ->circular(),
                TextColumn::make('entity_code')
                    ->label('Сущность')
                    ->formatStateUsing(fn (string $state): string => PublicationEntityRegistry::label($state))
                    ->badge(),
                TextColumn::make('title')
                    ->label('Название')
                    ->searchable(query: fn (Builder $query, string $search): Builder => static::applyTranslationSearch($query, $search))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByTranslation('title', $direction))
                    ->description(fn (Publication $record): string => $record->slug),
                TextColumn::make('categories')
                    ->label('Категории')
                    ->state(function (Publication $record): array {
                        return $record->summary?->categories
                            ?->map(fn ($term): ?string => $term->term?->name)
                            ->filter()
                            ->all();
                    })
                    ->badge()
                    ->listWithLineBreaks()
                    ->limitList(3),
                TextColumn::make('tags')
                    ->label('Теги')
                    ->state(function (Publication $record): array {
                        return $record->summary?->tags
                            ?->map(fn ($term): ?string => $term->term?->name)
                            ->filter()
                            ->all();
                    })
                    ->badge()
                    ->color('gray')
                    ->listWithLineBreaks()
                    ->limitList(3),
                TextColumn::make('status')
                    ->label('Статус')
                    ->formatStateUsing(fn ($state): string => $state instanceof PublicationStatus ? $state->label() : (PublicationStatus::tryFrom((string) $state)?->label() ?? (string) $state))
                    ->badge()
                    ->sortable(),
                TextColumn::make('published_at')
                    ->label('Публикация')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->placeholder('Не задано'),
                TextColumn::make('updated_at')
                    ->label('Обновлено')
                    ->since()
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('entity_code')
                    ->label('Сущность')
                    ->options(PublicationEntityRegistry::options()),
                SelectFilter::make('status')
                    ->label('Статус')
                    ->options(PublicationStatus::options()),
            ]);

        if (! $allowsMutations) {
            return $table
                ->recordActions([])
                ->toolbarActions([]);
        }

        $table = $table
            ->recordActions([
                EditAction::make(),
            ]);

        $actions = array_map(
            static fn (BulkActionDefinition $definition): BulkAction => BulkAction::make($definition->name())
                ->requiresConfirmation()
                ->action(static fn (Collection $records) => app(BulkActionDispatcher::class)->run($definition, $records)),
            $bulkActionDefinitions,
        );

        if ($actions !== []) {
            $table->pushBulkActions($actions);
        }

        return $table->toolbarActions([]);
    }

    protected static function applyTranslationSearch(Builder $query, string $search): Builder
    {
        $like = '%'.$search.'%';

        return $query->where(function (Builder $builder) use ($like): void {
            $builder
                ->whereTranslationLike('title', $like)
                ->orWhereTranslationLike('excerpt', $like)
                ->orWhereHas('translations', function (Builder $translationQuery) use ($like): void {
                    $translationQuery->whereRaw(
                        static::jsonTextExpression('content', $translationQuery).' like ?',
                        [$like],
                    );
                });
        });
    }

    protected static function jsonTextExpression(string $column, Builder $query): string
    {
        $qualifiedColumn = $query->qualifyColumn($column);

        return match ($query->getConnection()->getDriverName()) {
            'mysql', 'mariadb' => 'CAST('.$qualifiedColumn.' AS CHAR)',
            default => 'CAST('.$qualifiedColumn.' AS TEXT)',
        };
    }
}
