<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Schemas;

use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Init\Parties\Enums\PartyOrganizationType;

class PartyOrganizationProfileForm
{
    public static function make(): Section
    {
        return Section::make('Профиль организации')
            ->columns(2)
            ->schema([
                Select::make('organization_type')
                    ->label('Тип организации')
                    ->options(
                        PartyOrganizationType::options()
                    )
                    ->default(PartyOrganizationType::LLP->value)
                    ->required()
                    ->searchable(),
                TextInput::make('country_code')
                    ->label('Код страны')
                    ->default('kz')
                    ->maxLength(2),
                TextInput::make('short_name')
                    ->label('Короткое название')
                    ->maxLength(255),
                TextInput::make('full_legal_name')
                    ->label('Полное юридическое название')
                    ->required()
                    ->maxLength(255),
                KeyValue::make('meta')
                    ->label('Мета')
                    ->columnSpanFull(),
            ])
            ->collapsible();
    }
}
