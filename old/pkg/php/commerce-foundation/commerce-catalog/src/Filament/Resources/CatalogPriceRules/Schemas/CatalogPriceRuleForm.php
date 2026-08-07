<?php

namespace Init\Commerce\Catalog\Filament\Resources\CatalogPriceRules\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Enums\CatalogPriceMarkupType;

class CatalogPriceRuleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Правило наценки')
                    ->schema([
                        TextInput::make('name')
                            ->label('Код правила')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                        TextInput::make('min_base_price_amount')
                            ->label('Минимальная базовая цена')
                            ->numeric()
                            ->minValue(0),
                        TextInput::make('max_base_price_amount')
                            ->label('Максимальная базовая цена')
                            ->numeric()
                            ->minValue(0)
                            ->helperText('Пусто = без верхней границы.'),
                        Select::make('item_type')
                            ->label('Тип позиции')
                            ->options(CatalogItemType::options())
                            ->placeholder('Все типы')
                            ->native(false),
                        TextInput::make('currency')
                            ->label('Валюта')
                            ->length(3)
                            ->helperText('Пусто = правило подходит для любой валюты.'),
                        Select::make('markup_type')
                            ->label('Тип наценки')
                            ->options(CatalogPriceMarkupType::options())
                            ->default(CatalogPriceMarkupType::PERCENTAGE->value)
                            ->required(),
                        TextInput::make('markup_value')
                            ->label('Значение наценки')
                            ->numeric()
                            ->required()
                            ->helperText('Для percentage используется basis points: 2500 = 25%.'),
                        TextInput::make('priority')
                            ->label('Приоритет')
                            ->numeric()
                            ->default(100)
                            ->required(),
                        Toggle::make('is_active')
                            ->label('Активно')
                            ->default(true)
                            ->inline(false),
                    ])
                    ->columns(2),
            ]);
    }
}
