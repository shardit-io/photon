<?php

namespace Init\Commerce\Catalog\Filament\Resources\CatalogPriceRules\Tables;

use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Enums\CatalogPriceMarkupType;

class CatalogPriceRulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Правило')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('item_type')
                    ->label('Тип позиции')
                    ->formatStateUsing(function (BackedEnum|string|null $state): string {
                        $value = self::stateValue($state);

                        return $value === null
                            ? 'Все'
                            : (CatalogItemType::options()[$value] ?? $value);
                    }),
                TextColumn::make('currency')
                    ->label('Валюта')
                    ->formatStateUsing(fn (?string $state): string => blank($state) ? 'Все' : $state),
                TextColumn::make('min_base_price_amount')
                    ->label('От')
                    ->sortable(),
                TextColumn::make('max_base_price_amount')
                    ->label('До')
                    ->formatStateUsing(fn (mixed $state): string => $state === null ? '∞' : (string) $state)
                    ->sortable(),
                TextColumn::make('markup_type')
                    ->label('Тип')
                    ->badge()
                    ->formatStateUsing(function (BackedEnum|string|null $state): string {
                        $value = self::stateValue($state);

                        return $value === null
                            ? '—'
                            : (CatalogPriceMarkupType::options()[$value] ?? $value);
                    }),
                TextColumn::make('markup_value')
                    ->label('Значение')
                    ->sortable(),
                TextColumn::make('priority')
                    ->label('Приоритет')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Активно')
                    ->boolean(),
            ])
            ->defaultSort('priority', 'desc')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    private static function stateValue(BackedEnum|string|null $state): ?string
    {
        if ($state instanceof BackedEnum) {
            return (string) $state->value;
        }

        return $state;
    }
}
