<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Grid;
use Init\Parties\Enums\PartyStatus;
use Init\Parties\Enums\PartyType;
use Init\Parties\Ext\PartyFilamentExtRegistry;

class PartyBaseForm
{
    public static function make(bool $withExtensions = true)
    {
        $extensions = $withExtensions
            ? PartyFilamentExtRegistry::getFormComponents()
            : [];

        return Group::make()
            ->columns(2)
            ->schema([
                Select::make('type')
                    ->label('Тип')
                    ->options(PartyType::options())
                    ->default(PartyType::ORGANIZATION->value)
                    ->required()
                    ->searchable()
                    ->selectablePlaceholder(false)
                    ->live(),

                Select::make('status')
                    ->label('Статус')
                    ->options(PartyStatus::options())
                    ->default(PartyStatus::DRAFT->value)
                    ->required()
                    ->searchable()
                    ->selectablePlaceholder(false),

                Group::make()
                    ->relationship('personProfile')
                    ->schema([
                        PartyPersonProfileForm::make(),
                    ])
                    ->visible(fn($get) => $get('type') === PartyType::PERSON->value)
                    ->columnSpanFull(),

                Group::make()
                    ->relationship('organizationProfile')
                    ->schema([
                        PartyOrganizationProfileForm::make(),
                    ])
                    ->visible(fn($get) => $get('type') === PartyType::ORGANIZATION->value)
                    ->columnSpanFull(),

                Section::make('Дополнительно')
                    ->columnSpanFull()
                    ->visible(
                        filled($extensions)
                    )
                    ->schema([
                        Grid::make(4)
                            ->schema($extensions),
                    ]),
            ])->columnSpanFull();
    }
}
