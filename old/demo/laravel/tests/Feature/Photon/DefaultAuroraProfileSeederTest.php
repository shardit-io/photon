<?php

use Database\Seeders\DatabaseSeeder;
use Init\Core\Database\SeederRegistry;
use Init\Photon\Database\Seeders\RootSeeder as PhotonRootSeeder;
use Init\Photon\Profile\Views\ProfileView;
use Init\Photon\Profiles\Data\WebsiteProfileWorkspace;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Init\Settings\Support\LocaleRegistry;

it('registers and seeds the default aurora current website profile', function (): void {
    expect(SeederRegistry::builder()->get())->toContain(PhotonRootSeeder::class);

    $this->artisan('migrate:fresh', [
        '--force' => true,
        '--seed' => true,
    ])->assertSuccessful();

    $profile = ProfileView::query()
        ->where('key', 'aurora-current')
        ->first();

    expect($profile)->not->toBeNull()
        ->and($profile->name)->toBe('Aurora Current')
        ->and($profile->status)->toBe('active')
        ->and($profile->source['type'] ?? null)->toBe('preset')
        ->and($profile->source['sourceId'] ?? null)->toBe('aurora-current');

    $workspace = app(WebsiteProfileManager::class)->resolveWorkspace(
        new WebsiteProfileWorkspace((string) $profile->getKey(), 'main'),
    );

    $headerProps = $workspace['snapshot']['site']['regions']['header']['document']['blocks'][0]['props'] ?? [];
    $seededLocaleCodes = array_column(app(LocaleRegistry::class)->all(), 'code');
    $workspaceLocaleCodes = array_column(
        $workspace['snapshot']['site']['settings']['locales']['items'] ?? [],
        'code',
    );
    $homeDocumentLocaleCodes = array_keys(
        $workspace['snapshot']['pages']['home']['document']['name']['values'] ?? [],
    );

    sort($seededLocaleCodes);
    sort($workspaceLocaleCodes);
    sort($homeDocumentLocaleCodes);

    expect($workspace['snapshot']['pages']['home']['document']['name']['values']['en'] ?? null)
        ->toBe('Photon Showcase')
        ->and($seededLocaleCodes)->toBe(['en', 'ru'])
        ->and($workspaceLocaleCodes)->toBe(['en', 'ru'])
        ->and($homeDocumentLocaleCodes)->toBe(['en', 'ru'])
        ->and($workspace['snapshot']['site']['regions']['header']['document']['blocks'][0]['type'] ?? null)
        ->toBe('site-header-shell')
        ->and($headerProps['mobile']['sticky'] ?? null)
        ->toBeFalse()
        ->and($headerProps['mobile']['menu']['type'] ?? null)
        ->toBe('drawer')
        ->and($headerProps['mobile']['menu']['triggerPlacement'] ?? null)
        ->toBe('header')
        ->and($headerProps['mobile']['menu']['floating'] ?? null)
        ->toBeFalse()
        ->and($headerProps['mobile']['bottomMenu']['enabled'] ?? null)
        ->toBeTrue()
        ->and($headerProps['mobile']['bottomMenu']['showBurger'] ?? null)
        ->toBeTrue()
        ->and(array_key_exists('mobileMenuType', $headerProps))
        ->toBeFalse()
        ->and(array_key_exists('fixedTrigger', $headerProps['mobile']['menu'] ?? []))
        ->toBeFalse();
});

it('does not duplicate the seeded aurora current profile', function (): void {
    $this->artisan('migrate:fresh', [
        '--force' => true,
        '--seed' => true,
    ])->assertSuccessful();
    $this->seed(DatabaseSeeder::class);

    expect(ProfileView::query()->where('key', 'aurora-current')->count())->toBe(1);
});
