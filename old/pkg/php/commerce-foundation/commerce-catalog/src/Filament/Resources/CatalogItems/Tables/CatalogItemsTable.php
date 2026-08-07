<?php

namespace Init\Commerce\Catalog\Filament\Resources\CatalogItems\Tables;

use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Init\Commerce\Catalog\Enums\CatalogInventoryMode;
use Init\Commerce\Catalog\Enums\CatalogItemStatus;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Enums\CatalogPricingSource;

class CatalogItemsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sku')
                    ->label('SKU')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Название')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Тип')
                    ->badge()
                    ->formatStateUsing(function (BackedEnum|string|null $state): string {
                        $value = self::stateValue($state);

                        return $value === null
                            ? '—'
                            : (CatalogItemType::options()[$value] ?? $value);
                    })
                    ->color(function (BackedEnum|string|null $state): string {
                        return match (self::stateValue($state)) {
                            CatalogItemType::PRODUCT->value => 'primary',
                            CatalogItemType::SERVICE->value => 'info',
                            default => 'gray',
                        };
                    }),
                TextColumn::make('status')
                    ->label('Статус')
                    ->badge()
                    ->formatStateUsing(function (BackedEnum|string|null $state): string {
                        $value = self::stateValue($state);

                        return $value === null
                            ? '—'
                            : (CatalogItemStatus::options()[$value] ?? $value);
                    })
                    ->color(function (BackedEnum|string|null $state): string {
                        return match (self::stateValue($state)) {
                            CatalogItemStatus::DRAFT->value => 'warning',
                            CatalogItemStatus::ACTIVE->value => 'success',
                            CatalogItemStatus::ARCHIVED->value => 'gray',
                            default => 'gray',
                        };
                    }),
                TextColumn::make('base_price_amount')
                    ->label('База')
                    ->formatStateUsing(fn (mixed $state, $record): string => number_format((int) $state, 0, '.', ' ').' '.$record->currency)
                    ->sortable(),
                TextColumn::make('effective_price_amount')
                    ->label('Публичная цена')
                    ->formatStateUsing(fn (mixed $state, $record): string => number_format((int) $state, 0, '.', ' ').' '.$record->currency)
                    ->sortable(),
                TextColumn::make('pricing_source')
                    ->label('Источник')
                    ->badge()
                    ->formatStateUsing(function (BackedEnum|string|null $state): string {
                        $value = self::stateValue($state);

                        return $value === null
                            ? '—'
                            : (CatalogPricingSource::options()[$value] ?? $value);
                    })
                    ->color(function (BackedEnum|string|null $state): string {
                        return match (self::stateValue($state)) {
                            CatalogPricingSource::BASE->value => 'gray',
                            CatalogPricingSource::RULE->value => 'info',
                            CatalogPricingSource::MANUAL->value => 'warning',
                            default => 'gray',
                        };
                    }),
                TextColumn::make('inventory_mode')
                    ->label('Инвентарь')
                    ->badge()
                    ->formatStateUsing(function (BackedEnum|string|null $state): string {
                        $value = self::stateValue($state);

                        return $value === null
                            ? '—'
                            : (CatalogInventoryMode::options()[$value] ?? $value);
                    })
                    ->color(function (BackedEnum|string|null $state): string {
                        return match (self::stateValue($state)) {
                            CatalogInventoryMode::TRACKED->value => 'success',
                            CatalogInventoryMode::UNTRACKED->value => 'gray',
                            default => 'gray',
                        };
                    }),
                TextColumn::make('updated_at')
                    ->label('Обновлено')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->options(CatalogItemType::options()),
                SelectFilter::make('status')
                    ->options(CatalogItemStatus::options()),
                SelectFilter::make('inventory_mode')
                    ->options(CatalogInventoryMode::options()),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([]);
    }

    private static function stateValue(BackedEnum|string|null $state): ?string
    {
        if ($state instanceof BackedEnum) {
            return (string) $state->value;
        }

        return $state;
    }
}
