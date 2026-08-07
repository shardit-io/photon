<?php

namespace Init\Parties\Location;

use Init\Core\Filament\FilamentPluginRegistry;
use Init\Locations\Models\Location;
use Init\Parties\Ext\PartyAddressFilamentExtRegistry;
use Init\Parties\Location\Filament\Resources\PartyAddressLocations\Components\PartyAddressLocationPlateEntry;
use Init\Parties\Location\Filament\RootPlugin;
use Init\Parties\Location\Models\PartyAddressLocation;
use Init\Parties\Models\PartyAddress;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('parties-location')
            ->hasConfigFile()
            ->hasViews()
            ->hasMigration('create_party_address_locations_table');
    }

    public function packageRegistered(): void
    {
        FilamentPluginRegistry::registerPlugin(new RootPlugin());

        PartyAddressFilamentExtRegistry::registerFormComponent(PartyAddressLocationPlateEntry::make());
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        $this->setupRelations();
    }

    protected function setupRelations(): void
    {
        PartyAddress::resolveRelationUsing('locationBinding', function (PartyAddress $address) {
            return $address->hasOne(PartyAddressLocation::class, 'party_address_id', 'id');
        });

        Location::resolveRelationUsing('partyAddressBindings', function (Location $location) {
            return $location->hasMany(PartyAddressLocation::class, 'loc_id', 'id');
        });
    }
}
