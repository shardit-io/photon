<?php

namespace Init\Photon\Database\Seeders;

use Illuminate\Support\Facades\Schema;
use Init\Core\Database\PackageSeeder;
use Init\Photon\Profile\Views\ProfileView;
use Init\Photon\ProfileSeeding\PhotonProfileSeedSnapshotFactory;

class DefaultPhotonProfileSeeder extends PackageSeeder
{
    public function run(): void
    {
        $config = (array) config('photon.profile_seeding', []);

        if (($config['enabled'] ?? true) !== true) {
            return;
        }

        $sourceClass = 'Init\\Photon\\Profiles\\Data\\WebsiteProfileSource';
        $managerClass = 'Init\\Photon\\Profiles\\Services\\WebsiteProfileManager';

        if (! class_exists($sourceClass) || ! class_exists($managerClass)) {
            return;
        }

        if (! Schema::hasTable('photon_profile_views')) {
            return;
        }

        $profileKey = is_string($config['key'] ?? null) && trim((string) $config['key']) !== ''
            ? trim((string) $config['key'])
            : 'aurora-current';

        $seedActor = [
            'id' => 'seed:photon',
            'type' => 'system',
            'label' => 'Photon Seeder',
        ];
        $shouldActivate = ($config['activate'] ?? true) === true;
        $existingProfile = ProfileView::query()->where('key', $profileKey)->first();

        if ($existingProfile instanceof ProfileView) {
            if ($shouldActivate && $existingProfile->status !== 'active') {
                app($managerClass)->activateProfile((string) $existingProfile->getKey(), $seedActor);
            }

            return;
        }

        $sourceConfig = is_array($config['source'] ?? null) ? (array) $config['source'] : [];
        $source = new $sourceClass(
            type: is_string($sourceConfig['type'] ?? null) ? (string) $sourceConfig['type'] : 'preset',
            sourceId: is_string($sourceConfig['source_id'] ?? null) ? (string) $sourceConfig['source_id'] : 'aurora-current',
            sourceRevisionId: is_string($sourceConfig['source_revision_id'] ?? null) ? (string) $sourceConfig['source_revision_id'] : null,
        );

        app($managerClass)->createProfile(
            name: is_string($config['name'] ?? null) ? (string) $config['name'] : 'Aurora Current',
            source: $source,
            actor: $seedActor,
            tree: app(PhotonProfileSeedSnapshotFactory::class)->build(),
            key: $profileKey,
            activate: $shouldActivate,
        );
    }
}
