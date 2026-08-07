<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Init\Parties\Models\Party;
use Init\Parties\Filament\Cluster\Resources\Parties\Pages\ManagePartyAddress;
use Init\Parties\Filament\Cluster\Resources\Parties\Pages\ManagePartyContact;
use Init\Parties\Filament\Cluster\Resources\Parties\Pages\CreateParty;
use Init\Parties\Filament\Cluster\Resources\Parties\Pages\EditParty;
use Init\Parties\Filament\Cluster\Resources\Parties\Pages\ListParties;
use Init\Parties\Filament\Cluster\Resources\Parties\Schemas\PartyForm;
use Init\Parties\Filament\Cluster\Resources\Parties\Tables\PartiesTable;
use Init\Parties\Filament\Cluster\PartiesCluster;

class PartyResource extends Resource
{
    protected static ?string $model = Party::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;
    protected static ?string $cluster = PartiesCluster::class;

    protected static ?string $slug = 'parties';

    protected static ?string $navigationLabel = 'Участники';

    protected static ?string $modelLabel = 'Участник';

    protected static ?string $pluralModelLabel = 'Участники';

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function form(Schema $schema): Schema
    {
        return PartyForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PartiesTable::configure($table);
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
            'index' => ListParties::route('/'),
            'create' => CreateParty::route('/create'),
            'edit' => EditParty::route('/{record}/edit'),
            'contact' => ManagePartyContact::route('/{record}/contacts/{contact}'),
            'address' => ManagePartyAddress::route('/{record}/addresses/{address}'),
        ];
    }
}
