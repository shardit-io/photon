<?php

namespace Init\Locations\Filament\Cluster\Resources\LocationCountries\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LocationCountryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    TextInput::make('code')
                        ->label('ISO код')
                        ->required()
                        ->minLength(2)
                        ->maxLength(2)
                        ->unique(ignoreRecord: true),
                    TextInput::make('name')
                        ->label('Название')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('native_name')
                        ->label('Локальное название')
                        ->maxLength(255),
                    TextInput::make('flag')
                        ->label('Флаг')
                        ->maxLength(255),
                    TextInput::make('extract_url')
                        ->label('URL extract')
                        ->url()
                        ->maxLength(65535)
                        ->columnSpanFull(),
                    Textarea::make('meta')
                        ->label('Meta JSON')
                        ->rows(6)
                        ->formatStateUsing(fn ($state): ?string => is_array($state) ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $state)
                        ->dehydrateStateUsing(fn (?string $state): array => $state ? (json_decode($state, true) ?: []) : [] )
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->columnSpanFull(),
        ]);
    }
}
