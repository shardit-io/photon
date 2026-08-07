<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Tables;

use Dom\Text;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Colors\Color;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Init\Parties\Enums\PartyStatus;
use Init\Parties\Enums\PartyType;

class PartiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('type')
                    ->label('Тип')
                    ->formatStateUsing(fn($state) => PartyType::tryFrom($state)?->getLabel() ?? $state)
                    ->badge()
                    ->color(fn($state) => PartyType::tryFrom($state)?->getColor() ?? Color::Cyan)
                    ->sortable(),
                TextColumn::make('display_name')
                    ->label('Название/Имя')
                    ->getStateUsing(function ($record) {
                        return match ($record->type) {
                            'person' => trim(implode(' ', array_filter([
                                $record->personProfile?->last_name,
                                $record->personProfile?->first_name,
                                $record->personProfile?->middle_name,
                            ]))),
                            'organization' => $record->organizationProfile?->short_name
                                ?: $record->organizationProfile?->full_legal_name,
                            default => null,
                        };
                    }),
                SelectColumn::make('status')
                    ->label('Статус')
                    ->options(PartyStatus::options())
                    ->selectablePlaceholder(false)
                    ->searchableOptions()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('tags.name')
                    ->label('Теги')
                    ->badge()
                    ->listWithLineBreaks()
                    ->limitList(3)
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Создано')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->label('Обновлено')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->defaultSort('created_at', 'desc')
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
