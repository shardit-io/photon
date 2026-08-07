<?php

namespace Init\Settings\Filament\Resources\Locales;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Init\Settings\Filament\Resources\Locales\Pages\CreateLocaleSetting;
use Init\Settings\Filament\Resources\Locales\Pages\EditLocaleSetting;
use Init\Settings\Filament\Resources\Locales\Pages\ListLocaleSettings;
use Init\Settings\Filament\Resources\Locales\Schemas\LocaleSettingForm;
use Init\Settings\Filament\Resources\Locales\Tables\LocaleSettingsTable;
use Init\Settings\Models\LocaleSetting;
use UnitEnum;

/**
 * @deprecated When ES settings (SettingsView) are active, locale changes written here are ignored
 *             by LocaleRegistry at runtime. Register locale changes through the Settings resource
 *             (SaveSettings command) instead. This resource remains for legacy deployments only.
 */
class LocaleSettingResource extends Resource
{
    protected static ?string $model = LocaleSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static ?string $navigationLabel = 'Локали';

    protected static ?string $modelLabel = 'Локаль';

    protected static ?string $pluralModelLabel = 'Локали';

    protected static UnitEnum|string|null $navigationGroup = 'Настройки';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'label';

    public static function form(Schema $schema): Schema
    {
        return LocaleSettingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LocaleSettingsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLocaleSettings::route('/'),
            'create' => CreateLocaleSetting::route('/create'),
            'edit' => EditLocaleSetting::route('/{record}/edit'),
        ];
    }
}
