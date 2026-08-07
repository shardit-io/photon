<?php

namespace Init\Locations\Filament\Cluster\Resources\Locations;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Init\Locations\Filament\Cluster\LocationsCluster;
use Init\Locations\Filament\Cluster\Resources\Locations\Pages\CreateLocation;
use Init\Locations\Filament\Cluster\Resources\Locations\Pages\EditLocation;
use Init\Locations\Filament\Cluster\Resources\Locations\Pages\ListLocations;
use Init\Locations\Filament\Cluster\Resources\Locations\RelationManagers\ChildrenRelationManager;
use Init\Locations\Filament\Cluster\Resources\Locations\Schemas\LocationForm;
use Init\Locations\Filament\Cluster\Resources\Locations\Tables\LocationsTable;
use Init\Locations\Models\Location;

class LocationResource extends Resource
{
    protected static ?string $model = Location::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $cluster = LocationsCluster::class;

    protected static ?string $slug = 'items';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Локации';

    protected static ?string $modelLabel = 'Локация';

    protected static ?string $pluralModelLabel = 'Локации';

    public static function form(Schema $schema): Schema
    {
        return LocationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LocationsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ChildrenRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLocations::route('/'),
            'create' => CreateLocation::route('/create'),
            'edit' => EditLocation::route('/{record}/edit'),
        ];
    }
}
