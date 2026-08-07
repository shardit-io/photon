<?php

namespace Init\Parties\Membership\Filament\Resources\Memberships;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Init\Parties\Filament\Cluster\PartiesCluster;
use Init\Parties\Membership\Filament\Resources\Memberships\Pages\ListPartyUserMemberships;
use Init\Parties\Membership\Filament\Resources\Memberships\Pages\ManagePartyUserMemberships;
use Init\Parties\Membership\Filament\Resources\Memberships\Tables\PartyUserMembershipsTable;
use Init\Parties\Membership\Models\PartyUserMembership;
use Init\Parties\Membership\Support\PartyMembershipPresenter;
use Init\Parties\Models\Party;

class PartyUserMembershipResource extends Resource
{
    protected static ?string $model = PartyUserMembership::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $cluster = PartiesCluster::class;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'memberships';

    protected static ?string $navigationLabel = 'Доступы';

    protected static ?string $modelLabel = 'Доступ';

    protected static ?string $pluralModelLabel = 'Доступы';

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'party.organizationProfile',
                'party.personProfile',
                'user',
            ]);
    }

    public static function table(Table $table): Table
    {
        return PartyUserMembershipsTable::configure($table);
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
            'index' => ListPartyUserMemberships::route('/'),
            'party' => ManagePartyUserMemberships::route('/party/{party}'),
        ];
    }

    public static function getPartyLabel(Party $party): string
    {
        return PartyMembershipPresenter::partyLabel($party);
    }
}
