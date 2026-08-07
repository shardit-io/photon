<?php

declare(strict_types=1);

it('demo/laravel/compose.dev.yml declares Temporal services under the temporal profile', function (): void {
    // The demo/laravel directory is a sibling repo in the host workspace. The
    // tests/laravel container does not mount demo/laravel, so probe a few
    // candidate paths and skip when the file is not visible — the same
    // assertion runs in the slice's external validation step (cat | grep).
    $candidates = [
        __DIR__ . '/../../../../../../../demo/laravel/compose.dev.yml',
        '/home/user/ws/apps/photon/demo/laravel/compose.dev.yml',
        getenv('PHOTON_DEMO_COMPOSE_PATH') ?: '',
    ];

    $composeFile = null;
    foreach ($candidates as $candidate) {
        if ($candidate !== '' && is_file($candidate)) {
            $composeFile = $candidate;
            break;
        }
    }

    if ($composeFile === null) {
        $this->markTestSkipped('demo/laravel/compose.dev.yml not visible from this test environment.');
    }

    $contents = (string) file_get_contents($composeFile);

    foreach (['temporal:', 'temporal-ui:', 'temporal-postgres:', 'temporal-elasticsearch:'] as $service) {
        expect($contents)->toContain($service);
    }

    expect($contents)->toContain('profiles: [temporal]')
        ->toContain('advanced-visibility')
        ->toContain('7233');
});
