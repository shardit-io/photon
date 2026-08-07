<?php

namespace Init\Parties\Membership;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Init\Core\Database\SeederRegistry;
use Init\Core\Filament\FilamentPluginRegistry;
use Init\Parties\Ext\PartyFilamentExtRegistry;
use Init\Parties\Membership\Database\Seeders\RootSeeder;
use Init\Parties\Membership\Filament\Resources\Memberships\Components\PartyMembershipPlateEntry;
use Init\Parties\Membership\Filament\RootPlugin;
use Init\Parties\Membership\Models\PartyUserMembership;
use Init\Parties\Membership\Support\PartyMembershipUserConfig;
use Init\Parties\Models\Party;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('parties-membership')
            ->hasConfigFile()
            ->hasViews()
            ->hasMigration('create_party_user_memberships_table');
    }

    public function packageRegistered(): void
    {
        SeederRegistry::registerIfNotExists('init/parties-membership', [
            RootSeeder::class,
        ]);

        FilamentPluginRegistry::registerPlugin(new RootPlugin());
        PartyFilamentExtRegistry::registerFormComponent(PartyMembershipPlateEntry::make());
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        Route::prefix('api')
            ->middleware('api')
            ->group(__DIR__ . '/../routes/api.php');

        $this->setupPartyModels();
    }

    protected function setupPartyModels(): void
    {
        $userModel = PartyMembershipUserConfig::modelClass();

        Party::resolveRelationUsing('userMemberships', function (Party $party) {
            return $party->hasMany(PartyUserMembership::class, 'party_id', 'id');
        });

        Party::resolveRelationUsing('users', function (Party $party) use ($userModel) {
            return $party->belongsToMany($userModel, 'party_user_memberships', 'party_id', 'user_id')
                ->withPivot(['id', 'role', 'status', 'meta'])
                ->withTimestamps();
        });

        $userModel::resolveRelationUsing('partyMemberships', function (Model $user) {
            return $user->hasMany(PartyUserMembership::class, 'user_id', $user->getKeyName());
        });

        $userModel::resolveRelationUsing('parties', function (Model $user) {
            return $user->belongsToMany(Party::class, 'party_user_memberships', 'user_id', 'party_id')
                ->withPivot(['id', 'role', 'status', 'meta'])
                ->withTimestamps();
        });
    }
}
