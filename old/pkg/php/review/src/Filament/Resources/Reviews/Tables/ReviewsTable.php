<?php

namespace Init\Review\Filament\Resources\Reviews\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Init\Review\Enums\ReviewStatus;
use Init\Review\Models\Review;
use Init\Review\Support\ReviewSubjectRegistry;

class ReviewsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ...static::subjectColumns(),
                ...static::sharedColumns(),
            ])
            ->filters([
                ...static::sharedFilters(),
                SelectFilter::make('subject_type')
                    ->label('Тип объекта')
                    ->options(app(ReviewSubjectRegistry::class)->options()),
                static::subjectIdFilter(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function configureForRelationManager(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns(static::sharedColumns())
            ->filters(static::sharedFilters());
    }

    protected static function subjectColumns(): array
    {
        return [
            TextColumn::make('subject_type')
                ->label('Тип объекта')
                ->state(fn (Review $record): ?string => app(ReviewSubjectRegistry::class)->labelForType($record->subject_type))
                ->badge(),

            TextColumn::make('subject_label')
                ->label('Объект')
                ->state(fn (Review $record): ?string => app(ReviewSubjectRegistry::class)->labelForRecord($record->subject))
                ->description(fn (Review $record): string => $record->subject_id),
        ];
    }

    protected static function sharedColumns(): array
    {
        return [
            TextColumn::make('author_name')
                ->label('Автор')
                ->searchable(),

            TextColumn::make('rating')
                ->label('Оценка')
                ->badge()
                ->sortable(),

            TextColumn::make('status')
                ->label('Статус')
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
        ];
    }

    protected static function sharedFilters(): array
    {
        return [
            SelectFilter::make('status')
                ->label('Статус')
                ->options(ReviewStatus::options()),
        ];
    }

    protected static function subjectIdFilter(): Filter
    {
        return Filter::make('subject_id')
            ->label('ID объекта')
            ->form([
                \Filament\Forms\Components\TextInput::make('value')
                    ->label('ID объекта'),
            ])
            ->query(fn (Builder $query, array $data): Builder => $query->when(
                filled($data['value'] ?? null),
                fn (Builder $builder): Builder => $builder->where('subject_id', $data['value'])
            ));
    }
}
