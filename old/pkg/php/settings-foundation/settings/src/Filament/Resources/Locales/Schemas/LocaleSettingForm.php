<?php

namespace Init\Settings\Filament\Resources\Locales\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Schema as DbSchema;
use Init\Settings\Enums\LocaleStatus;
use Init\Settings\Models\LocaleSetting;
use Init\Settings\Models\SettingsView;

class LocaleSettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Внимание')
                    ->description('ES-настройки активны. Изменения локалей здесь игнорируются в рантайме — LocaleRegistry читает из SettingsView. Управляйте локалями через ресурс Настройки (команда SaveSettings).')
                    ->visible(static function (): bool {
                        return DbSchema::hasTable((new SettingsView)->getTable())
                            && SettingsView::query()->exists();
                    })
                    ->schema([]),
                Section::make('Локаль')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextInput::make('code')
                                    ->label('Код')
                                    ->required()
                                    ->maxLength(64)
                                    ->unique(ignoreRecord: true)
                                    ->disabled(fn (?LocaleSetting $record): bool => $record !== null),

                                TextInput::make('label')
                                    ->label('Название')
                                    ->required()
                                    ->maxLength(255),

                                Select::make('status')
                                    ->label('Статус')
                                    ->options(LocaleStatus::options())
                                    ->default(LocaleStatus::ACTIVE->value)
                                    ->required()
                                    ->disabled(fn (Get $get): bool => (bool) $get('is_default'))
                                    ->live(),

                                Toggle::make('is_default')
                                    ->label('Основная локаль')
                                    ->default(false)
                                    ->live()
                                    ->afterStateUpdated(static function (Set $set, bool $state): void {
                                        if ($state) {
                                            $set('status', LocaleStatus::ACTIVE->value);
                                        }
                                    }),

                                TextInput::make('sort_order')
                                    ->label('Порядок')
                                    ->numeric()
                                    ->default(0),
                            ]),
                    ]),
            ]);
    }
}
