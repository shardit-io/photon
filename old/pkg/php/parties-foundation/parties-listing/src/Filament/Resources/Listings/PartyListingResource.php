<?php

namespace Init\Parties\Listing\Filament\Resources\Listings;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Init\Parties\Filament\Cluster\PartiesCluster;
use Init\Parties\Listing\Ext\PartyListingFilamentExtRegistry;
use Init\Parties\Listing\Filament\Resources\Listings\Pages\ManagePartyAddressListing;
use Init\Parties\Listing\Filament\Resources\Listings\Pages\ManagePartyContactListing;
use Init\Parties\Listing\Filament\Resources\Listings\Pages\ListListings;
use Init\Parties\Listing\Filament\Resources\Listings\Pages\ManagePartyListing;
use Init\Parties\Listing\Filament\Resources\Listings\Tables\ListingsTable;
use Init\Parties\Listing\Models\PartyListing;
use Init\Parties\Listing\Support\PartyListingSubjectPresenter;
use Init\Parties\Models\Party;

class PartyListingResource extends Resource
{
    protected static ?string $model = PartyListing::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $cluster = PartiesCluster::class;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'listings';

    protected static ?string $navigationLabel = 'Объявления';

    protected static ?string $modelLabel = 'Объявление';

    protected static ?string $pluralModelLabel = 'Объявления';

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withTranslation()
            ->with([
                'party.organizationProfile',
                'party.personProfile',
                'subject',
                'terms',
            ]);
    }

    public static function table(Table $table): Table
    {
        return ListingsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return PartyListingFilamentExtRegistry::getRelationManagers();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListListings::route('/'),
            'party' => ManagePartyListing::route('/party/{party}'),
            'contact' => ManagePartyContactListing::route('/party/{party}/contacts/{contact}'),
            'address' => ManagePartyAddressListing::route('/party/{party}/addresses/{address}'),
        ];
    }

    public static function getPartyLabel(Party $party): string
    {
        return PartyListingSubjectPresenter::partyLabel($party);
    }
}
