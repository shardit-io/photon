<?php

use Database\Seeders\DatabaseSeeder;
use Init\Core\Database\SeederRegistry;
use Init\Photon\Database\Seeders\RootSeeder as PhotonRootSeeder;
use Init\Photon\Profile\Views\ProfileView;
use Init\Photon\Profiles\Data\WebsiteProfileWorkspace;
use Init\Photon\Profiles\Services\WebsiteProfileManager;

it('registers and seeds the default aurora current website profile', function (): void {
    expect(SeederRegistry::builder()->get())->toContain(PhotonRootSeeder::class);

    $this->seed(DatabaseSeeder::class);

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

    expect($workspace['snapshot']['pages']['home']['document']['name']['values']['en'] ?? null)
        ->toBe('Photon Showcase')
        ->and($workspace['snapshot']['site']['regions']['header']['document']['blocks'][0]['type'] ?? null)
        ->toBe('site-header-shell');
});

it('does not duplicate the seeded aurora current profile', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(ProfileView::query()->where('key', 'aurora-current')->count())->toBe(1);
});
