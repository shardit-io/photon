<?php

namespace Init\Parties\Filament\Cluster\Resources\PartyTags\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

class PartyTagMainSection
{
    public static function make(): Section
    {
        return Section::make('Основные данные')
            ->columns(2)
            ->schema([
                TextInput::make('code')
                    ->label('Код')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('name')
                    ->label('Название')
                    ->required()
                    ->maxLength(255),
            ]);
    }
}
