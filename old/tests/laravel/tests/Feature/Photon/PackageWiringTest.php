<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

it('exposes auto-registered photon integrations through the app adapter', function () {
    Sanctum::actingAs(makePhotonWiringAdminUser());

    $response = $this->getJson('/api/photon/v1/integrations')
        ->assertOk();

    $modules = collect($response->json('integrations'))
        ->pluck('module')
        ->filter()
        ->values()
        ->all();

    expect($modules)->toContain('publication-photon');
    expect($modules)->toContain('commerce-photon');
});

it('resolves site settings extensions through the app adapter', function () {
    Sanctum::actingAs(makePhotonWiringAdminUser());

    $this->postJson('/api/photon/v1/pages', [
        'name' => 'Wiring demo',
        'route' => '/wiring-demo',
    ])
        ->assertCreated()
        ->assertJsonStructure([
            'site' => [
                'settings' => [
                    'locales' => [
                        'items',
                    ],
                    'interactions' => [
                        'actionInstances',
                        'triggerBindings',
                        'guardInstances',
                    ],
                    'componentLibrary' => [
                        'items',
                    ],
                ],
            ],
        ]);
});

it('merges commerce photon localization manifest rules used by seeded pages', function () {
    $manifest = config('photon.localization_manifest');

    expect($manifest['commerce-photon::commerce-product-grid']['localized'])
        ->toContain('addToCartLabel');
    expect($manifest['commerce-photon::commerce-order-list']['localized'])
        ->toContain('authLabel');
});

it('merges auth photon localization manifest rules used by account pages', function () {
    $manifest = config('photon.localization_manifest');

    expect($manifest)->toHaveKey('auth-photon::auth-account-shell');
    expect($manifest['auth-photon::auth-account-shell']['localized'])
        ->toContain('eyebrow', 'signedOutTitle', 'signInLabel');
    expect($manifest['auth-photon::auth-account-shell']['shared'])
        ->toContain('disabledTabIds');
});

function makePhotonWiringAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    /** @var User $user */
    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}
