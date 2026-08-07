<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Schemas;

use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Init\Parties\Ext\PartyContactFilamentExtRegistry;

class PartyContactForm
{
    public static function fields(): array
    {
        return [
            Select::make('type')
                ->label('Тип')
                ->options([
                    'email' => 'Email',
                    'phone' => 'Телефон',
                    'whatsapp' => 'WhatsApp',
                    'telegram' => 'Telegram',
                    'website' => 'Website',
                    'other' => 'Другое',
                ])
                ->required()
                ->searchable(),
            Select::make('label')
                ->label('Метка')
                ->options([
                    'work' => 'Рабочий',
                    'personal' => 'Личный',
                    'support' => 'Поддержка',
                    'sales' => 'Продажи',
                    'primary' => 'Основной',
                ])
                ->searchable(),
            TextInput::make('value')
                ->label('Значение')
                ->required()
                ->maxLength(255),
            TextInput::make('normalized_value')
                ->label('Нормализованное значение')
                ->required()
                ->maxLength(255),
            Toggle::make('is_primary')
                ->label('Основной'),
            TextInput::make('sort_order')
                ->label('Порядок')
                ->numeric()
                ->default(0),
            KeyValue::make('meta')
                ->label('Meta')
                ->columnSpanFull(),
        ];
    }

    public static function pageSchema(): array
    {
        $extensions = PartyContactFilamentExtRegistry::getFormComponents();

        return [
            Section::make('Контакт')
                ->schema(static::fields())
                ->columns(2),

            Section::make('Расширения')
                ->schema($extensions)
                ->visible(filled($extensions)),
        ];
    }

    public static function itemLabel(array $state): ?string
    {
        return $state['value'] ?? null;
    }
}
