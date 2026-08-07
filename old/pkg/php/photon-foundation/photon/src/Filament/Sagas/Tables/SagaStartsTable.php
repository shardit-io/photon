<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Sagas\Tables;

use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Init\Photon\VersionedState\Sagas\SagaStartView;

final class SagaStartsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('aggregate_id')
                    ->label('Aggregate')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('workflow_class')
                    ->label('Workflow')
                    ->formatStateUsing(static fn (string $state): string => class_basename($state))
                    ->description(static fn (SagaStartView $record): string => $record->workflow_class)
                    ->wrap()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('retry_count')
                    ->label('Retries')
                    ->sortable(),
                TextColumn::make('failure_message')
                    ->label('Last Error')
                    ->wrap(),
                TextColumn::make('started_at')
                    ->label('Started')
                    ->since()
                    ->sortable(),
                TextColumn::make('terminal_at')
                    ->label('Terminal')
                    ->since()
                    ->sortable(),
                TextColumn::make('temporal_web_url')
                    ->label('Temporal')
                    ->state(static fn (SagaStartView $record): ?string => $record->temporalWebUrl())
                    ->url(static fn (SagaStartView $record): ?string => $record->temporalWebUrl(), shouldOpenInNewTab: true)
                    ->toggleable(),
            ])
            ->filters([
                Filter::make('aggregate_id')
                    ->form([
                        TextInput::make('value')->label('Aggregate ID'),
                    ])
                    ->query(static fn ($query, array $data) => $query->when(
                        filled($data['value'] ?? null),
                        static fn ($query) => $query->where('aggregate_id', (string) $data['value']),
                    )),
                SelectFilter::make('status')
                    ->options(fn (): array => SagaStartView::query()
                        ->distinct()
                        ->orderBy('status')
                        ->pluck('status', 'status')
                        ->all()),
                SelectFilter::make('workflow_class')
                    ->label('Workflow')
                    ->options(fn (): array => SagaStartView::query()
                        ->distinct()
                        ->orderBy('workflow_class')
                        ->pluck('workflow_class', 'workflow_class')
                        ->all()),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
