<?php

namespace Init\Locations\Filament\Cluster\Resources\Locations\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LocationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Основное')
                ->schema([
                    Select::make('country_id')
                        ->label('Страна')
                        ->relationship('country', 'name')
                        ->searchable()
                        ->preload()
                        ->required(),
                    Select::make('parent_id')
                        ->label('Родитель')
                        ->relationship('parent', 'name')
                        ->searchable()
                        ->preload()
                        ->hidden(fn ($livewire): bool => $livewire instanceof RelationManager),
                    TextInput::make('type')
                        ->label('Тип')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('source')
                        ->label('Источник')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('name')
                        ->label('Название')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('native_name')
                        ->label('Локальное название')
                        ->maxLength(255),
                    TextInput::make('slug')
                        ->label('Slug')
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->maxLength(255),
                    TextInput::make('canonical_slug')
                        ->label('Canonical slug')
                        ->unique(ignoreRecord: true)
                        ->maxLength(255),
                ])
                ->columns(2)
                ->columnSpanFull(),
            Section::make('OSM и координаты')
                ->schema([
                    TextInput::make('osm_type')
                        ->label('OSM тип')
                        ->maxLength(255),
                    TextInput::make('osm_id')
                        ->label('OSM ID')
                        ->numeric(),
                    TextInput::make('admin_level')
                        ->label('Admin level')
                        ->numeric(),
                    TextInput::make('place_type')
                        ->label('Place type')
                        ->maxLength(255),
                    TextInput::make('center_lat')
                        ->label('Широта')
                        ->numeric(),
                    TextInput::make('center_lng')
                        ->label('Долгота')
                        ->numeric(),
                    Toggle::make('is_searchable')
                        ->label('Доступна в поиске')
                        ->default(true),
                    Toggle::make('is_active')
                        ->label('Активна')
                        ->default(true),
                    Textarea::make('meta')
                        ->label('Meta JSON')
                        ->rows(8)
                        ->formatStateUsing(fn ($state): ?string => is_array($state) ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $state)
                        ->dehydrateStateUsing(fn (?string $state): array => $state ? (json_decode($state, true) ?: []) : [])
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->columnSpanFull(),
        ]);
    }
}
