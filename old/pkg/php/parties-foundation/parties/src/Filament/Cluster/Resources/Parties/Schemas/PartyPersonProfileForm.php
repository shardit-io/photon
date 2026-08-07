<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Init\Parties\Enums\PartyPersonGender;

class PartyPersonProfileForm
{
    public static function make(): Section
    {
        return Section::make('Профиль физического лица')
            ->columns(2)
            ->schema([
                TextInput::make('first_name')
                    ->label('Имя')
                    ->required()
                    ->maxLength(255),
                TextInput::make('last_name')
                    ->label('Фамилия')
                    ->required()
                    ->maxLength(255),
                TextInput::make('middle_name')
                    ->label('Отчество')
                    ->maxLength(255),
                DatePicker::make('birth_date')
                    ->label('Дата рождения'),
                TextInput::make('citizenship_country_code')
                    ->label('Код страны гражданства')
                    ->default('kz')
                    ->maxLength(2),
                Select::make('gender')
                    ->label('Пол')
                    ->options(PartyPersonGender::options())
                    ->default(PartyPersonGender::NOT_SPECIFIED->value)
                    ->required(),
                KeyValue::make('meta')
                    ->label('Meta')
                    ->columnSpanFull(),
            ])
            ->collapsible();
    }
}
