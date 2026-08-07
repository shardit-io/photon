<?php

namespace Init\Commerce\Catalog\Filament\Resources\CatalogItems\Schemas;

use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Init\Commerce\Catalog\Enums\CatalogInventoryMode;
use Init\Commerce\Catalog\Enums\CatalogItemStatus;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Enums\CatalogPricingSource;
use Init\Commerce\Catalog\Ext\CatalogItemFilamentExtRegistry;

class CatalogItemForm
{
    public static function configure(Schema $schema): Schema
    {
        $extensions = array_map(
            static fn (mixed $component): mixed => is_callable($component) ? $component() : $component,
            CatalogItemFilamentExtRegistry::getFormComponents(),
        );

        $tabs = [
            Tabs\Tab::make('Основное')
                ->schema([static::detailsSection()]),
            Tabs\Tab::make('Ценообразование')
                ->schema([static::pricingSection()]),
            Tabs\Tab::make('Исполнение')
                ->schema([static::fulfillmentSection()]),
        ];

        if (filled($extensions)) {
            $tabs[] = Tabs\Tab::make('Расширения')
                ->schema([
                    Grid::make([
                        'default' => 1,
                        'md' => 2,
                        'xl' => 4,
                    ])->schema($extensions),
                ]);
        }

        return $schema
            ->components([
                Tabs::make('CatalogItemTabs')
                    ->tabs($tabs)
                    ->columnSpanFull(),
            ]);
    }

    protected static function detailsSection(): Section
    {
        return Section::make('Карточка позиции')
            ->schema([
                Select::make('type')
                    ->label('Тип')
                    ->options(CatalogItemType::options())
                    ->default(CatalogItemType::PRODUCT->value)
                    ->required()
                    ->native(false),
                Select::make('status')
                    ->label('Статус')
                    ->options(CatalogItemStatus::options())
                    ->default(CatalogItemStatus::DRAFT->value)
                    ->required()
                    ->native(false),
                TextInput::make('sku')
                    ->label('SKU')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),
                TextInput::make('name')
                    ->label('Название')
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (string $operation, mixed $state, callable $set) => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null)
                    ->maxLength(255),
                TextInput::make('slug')
                    ->label('Slug')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),
                Textarea::make('description')
                    ->label('Описание')
                    ->rows(5)
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    protected static function pricingSection(): Section
    {
        return Section::make('Публичная цена')
            ->schema([
                TextInput::make('base_price_amount')
                    ->label('Базовая цена, minor units')
                    ->numeric()
                    ->default(0)
                    ->minValue(0)
                    ->required(),
                TextInput::make('currency')
                    ->label('Валюта')
                    ->default(config('commerce_catalog.default_currency', 'KZT'))
                    ->required()
                    ->length(3),
                TextInput::make('manual_price_amount')
                    ->label('Ручная публичная цена')
                    ->numeric()
                    ->minValue(0)
                    ->helperText('Если заполнено, имеет приоритет над global markup rules.'),
                TextInput::make('effective_price_amount')
                    ->label('Итоговая цена')
                    ->disabled()
                    ->dehydrated(false),
                Select::make('pricing_source')
                    ->label('Источник')
                    ->options(CatalogPricingSource::options())
                    ->disabled()
                    ->dehydrated(false)
                    ->native(false),
            ])
            ->columns(2);
    }

    protected static function fulfillmentSection(): Section
    {
        return Section::make('Fulfillment')
            ->schema([
                Select::make('inventory_mode')
                    ->label('Режим инвентаря')
                    ->options(CatalogInventoryMode::options())
                    ->default(CatalogInventoryMode::TRACKED->value)
                    ->required()
                    ->native(false),
                TextInput::make('service_duration_minutes')
                    ->label('Длительность услуги, мин')
                    ->numeric()
                    ->minValue(1)
                    ->helperText('Используется только для service-позиций.'),
                KeyValue::make('meta')
                    ->label('Meta')
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }
}
