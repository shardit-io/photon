<?php

namespace Init\Locations\Filament\Cluster\Resources\LocationCountries;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Init\Locations\Filament\Cluster\LocationsCluster;
use Init\Locations\Filament\Cluster\Resources\LocationCountries\Pages\CreateLocationCountry;
use Init\Locations\Filament\Cluster\Resources\LocationCountries\Pages\EditLocationCountry;
use Init\Locations\Filament\Cluster\Resources\LocationCountries\Pages\ListLocationCountries;
use Init\Locations\Filament\Cluster\Resources\LocationCountries\Schemas\LocationCountryForm;
use Init\Locations\Filament\Cluster\Resources\LocationCountries\Tables\LocationCountriesTable;
use Init\Locations\Models\LocationCountry;

class LocationCountryResource extends Resource
{
    protected static ?string $model = LocationCountry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $cluster = LocationsCluster::class;

    protected static ?string $slug = 'countries';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Страны';

    protected static ?string $modelLabel = 'Страна';

    protected static ?string $pluralModelLabel = 'Страны';

    public static function form(Schema $schema): Schema
    {
        return LocationCountryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LocationCountriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLocationCountries::route('/'),
            'create' => CreateLocationCountry::route('/create'),
            'edit' => EditLocationCountry::route('/{record}/edit'),
        ];
    }
}
