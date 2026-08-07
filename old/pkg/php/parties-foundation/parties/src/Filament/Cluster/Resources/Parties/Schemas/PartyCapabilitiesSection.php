<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Init\Parties\Enums\PartyCapabilityEnum;
use Init\Parties\Enums\PartyCapabilityStatus;

class PartyCapabilitiesSection
{
    public static function make(): Section
    {
        return Section::make('Возможности')
            ->schema([
                Repeater::make('capabilities')
                    ->relationship('capabilities')
                    ->label('Возможности')
                    ->hiddenLabel()
                    ->defaultItems(0)
                    ->columns(2)
                    ->schema([
                        Select::make('capability')
                            ->label('Capability')
                            ->options(PartyCapabilityEnum::options())
                            ->required()
                            ->searchable(),
                        Select::make('status')
                            ->label('Статус')
                            ->options(PartyCapabilityStatus::options())
                            ->required()
                            ->searchable(),
                        DateTimePicker::make('enabled_at')
                            ->label('Включено с'),
                        DateTimePicker::make('disabled_at')
                            ->label('Отключено с'),
                        KeyValue::make('meta')
                            ->label('Meta')
                            ->columnSpanFull(),
                    ])
                    ->itemLabel(fn(array $state): ?string => $state['capability'] ?? null),
            ])
            ->collapsible();
    }
}
