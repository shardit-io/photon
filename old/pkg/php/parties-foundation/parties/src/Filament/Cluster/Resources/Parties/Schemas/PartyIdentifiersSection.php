<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Init\Parties\Enums\PartyIdentifierEnum;

class PartyIdentifiersSection
{
    public static function make(): Section
    {
        return Section::make('Идентификаторы')
            ->schema([
                Repeater::make('identifiers')
                    ->relationship('identifiers')
                    ->label('Идентификаторы')
                    ->defaultItems(0)
                    ->columns(2)
                    ->schema([
                        Select::make('type')
                            ->label('Тип')
                            ->options(PartyIdentifierEnum::options())
                            ->required()
                            ->searchable(),
                        Toggle::make('is_primary')
                            ->label('Основной'),
                        TextInput::make('value')
                            ->label('Значение')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('normalized_value')
                            ->label('Нормализованное значение')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('country_code')
                            ->label('Код страны')
                            ->maxLength(5),
                        TextInput::make('issuer')
                            ->label('Кем выдан')
                            ->maxLength(255),
                        DatePicker::make('issued_at')
                            ->label('Дата выдачи'),
                        DatePicker::make('expires_at')
                            ->label('Срок действия до'),
                        KeyValue::make('meta')
                            ->label('Meta')
                            ->columnSpanFull(),
                    ])
                    ->itemLabel(fn(array $state): ?string => $state['value'] ?? null),
            ])
            ->collapsible();
    }
}
