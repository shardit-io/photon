<?php

namespace Init\Parties\Location\Filament\Resources\PartyAddressLocations;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Init\Parties\Filament\Cluster\PartiesCluster;
use Init\Parties\Location\Filament\Resources\PartyAddressLocations\Pages\ManagePartyAddressLocation;
use Init\Parties\Location\Models\PartyAddressLocation;

class PartyAddressLocationResource extends Resource
{
    protected static ?string $model = PartyAddressLocation::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    protected static ?string $cluster = PartiesCluster::class;

    protected static ?string $slug = 'address-locations';

    protected static ?string $navigationLabel = 'Локации адресов';

    protected static ?string $modelLabel = 'Локация адреса';

    protected static ?string $pluralModelLabel = 'Локации адресов';

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function table(Table $table): Table
    {
        return $table;
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'address' => ManagePartyAddressLocation::route('/party/{party}/addresses/{address}'),
        ];
    }
}
