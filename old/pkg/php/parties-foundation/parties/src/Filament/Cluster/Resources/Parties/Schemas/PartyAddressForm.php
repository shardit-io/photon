<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Schemas;

use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Init\Parties\Ext\PartyAddressFilamentExtRegistry;
use Init\Parties\Filament\YandexMap\YandexMapPoint;

class PartyAddressForm
{
    public static function fields(): array
    {
        return [
            Select::make('type')
                ->label('Тип')
                ->options([
                    'legal' => 'Юридический',
                    'actual' => 'Фактический',
                    'mailing' => 'Почтовый',
                    'billing' => 'Платежный',
                    'shipping' => 'Доставки',
                    'office' => 'Офис',
                    'other' => 'Другое',
                ])
                ->required()
                ->searchable(),
            TextInput::make('label')
                ->label('Метка')
                ->maxLength(255),
            Toggle::make('is_primary')
                ->label('Основной'),
            TextInput::make('sort_order')
                ->label('Порядок')
                ->numeric()
                ->default(0),
            TextInput::make('latitude')
                ->label('Широта')
                ->numeric(),
            TextInput::make('longitude')
                ->label('Долгота')
                ->numeric(),
            YandexMapPoint::make('map_point')
                ->label('Карта')
                ->coordinatesFields('latitude', 'longitude')
                ->dehydrated(false)
                ->columnSpanFull(),
            static::geoFieldsSection(),
            KeyValue::make('meta')
                ->label('Meta')
                ->columnSpanFull(),
        ];
    }

    public static function pageSchema(): array
    {
        $extensions = PartyAddressFilamentExtRegistry::getFormComponents();

        return [
            Section::make('Адрес')
                ->schema(static::fields())
                ->columns(3),

            Section::make('Расширения')
                ->schema($extensions)
                ->visible(filled($extensions)),
        ];
    }

    public static function itemLabel(array $state): ?string
    {
        return $state['geo_formatted_address'] ?? ($state['custom_formatted_address'] ?? null);
    }

    public static function geoFieldsSection(): Tabs
    {
        $fields = [
            'country' => 'Страна',
            'country_code' => 'Код страны',
            'region' => 'Регион',
            'city' => 'Город',
            'settlement' => 'Населенный пункт',
            'district' => 'Район',
            'microdistrict' => 'Микрорайон',
            'street' => 'Улица',
            'house' => 'Дом',
            'building' => 'Строение',
            'apartment' => 'Квартира',
            'postal_code' => 'Индекс',
            'formatted_address' => 'Полный адрес',
        ];

        $allRows = [];
        foreach ($fields as $field => $label) {
            $inputs = [];
            $columnsConfig = [
                ['prefix' => 'geo', 'hint' => 'Геокодер'],
                ['prefix' => 'custom', 'hint' => 'Пользовательские данные'],
            ];

            foreach ($columnsConfig as $config) {
                $prefix = $config['prefix'];
                $hint = $config['hint'];

                $inputs[] = TextInput::make("{$prefix}_{$field}")
                    ->hiddenLabel()
                    ->helperText($hint);
            }

            $allRows[] = Section::make($label)
                ->compact()
                ->schema([
                    Grid::make(count($columnsConfig))
                        ->schema($inputs),
                ]);
        }

        $customRows = [];
        $geoRows = [];
        foreach ($fields as $field => $label) {
            $customRows[] = TextInput::make("custom_{$field}")
                ->label($label)
                ->helperText('Пользовательские данные');
            $geoRows[] = TextInput::make("geo_{$field}")
                ->label($label)
                ->helperText('Геокодер');
        }

        return Tabs::make('Гео Данные')->schema([
            Tab::make('Пользовательские')->schema($customRows)->columns(3),
            Tab::make('Геокодер')->schema($geoRows)->columns(3),
            Tab::make('Все')->schema($allRows)->columns(3),
        ])->columnSpanFull();
    }
}
