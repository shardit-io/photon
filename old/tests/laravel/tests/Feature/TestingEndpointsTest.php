<?php

use Illuminate\Support\Facades\File;
use Init\Photon\Profiles\Models\WebsiteProfile;

afterEach(function (): void {
    putenv('E2E_ENABLE_TEST_ENDPOINTS');
    putenv('E2E_TEST_ENDPOINT_TOKEN');
    putenv('E2E_ALLOW_DATABASE_RESET');
    unset(
        $_ENV['E2E_ENABLE_TEST_ENDPOINTS'],
        $_ENV['E2E_TEST_ENDPOINT_TOKEN'],
        $_ENV['E2E_ALLOW_DATABASE_RESET'],
        $_SERVER['E2E_ENABLE_TEST_ENDPOINTS'],
        $_SERVER['E2E_TEST_ENDPOINT_TOKEN'],
        $_SERVER['E2E_ALLOW_DATABASE_RESET'],
    );
});

function enableTestingEndpoints(string $token = 'test-endpoint-token-123456789012345678901234567890'): string
{
    putenv('E2E_ENABLE_TEST_ENDPOINTS=true');
    putenv("E2E_TEST_ENDPOINT_TOKEN={$token}");
    putenv('E2E_ALLOW_DATABASE_RESET=true');
    $_ENV['E2E_ENABLE_TEST_ENDPOINTS'] = 'true';
    $_ENV['E2E_TEST_ENDPOINT_TOKEN'] = $token;
    $_ENV['E2E_ALLOW_DATABASE_RESET'] = 'true';
    $_SERVER['E2E_ENABLE_TEST_ENDPOINTS'] = 'true';
    $_SERVER['E2E_TEST_ENDPOINT_TOKEN'] = $token;
    $_SERVER['E2E_ALLOW_DATABASE_RESET'] = 'true';

    return $token;
}

it('keeps e2e testing endpoints disabled unless explicitly enabled', function () {
    putenv('E2E_ENABLE_TEST_ENDPOINTS=false');
    $_ENV['E2E_ENABLE_TEST_ENDPOINTS'] = 'false';
    $_SERVER['E2E_ENABLE_TEST_ENDPOINTS'] = 'false';

    $this->withHeader('X-E2E-Test-Token', str_repeat('a', 32))
        ->post('/__testing/reset-database')
        ->assertNotFound();
    $this->withHeader('X-E2E-Test-Token', str_repeat('a', 32))
        ->get('/__testing/request-counts?endpoint[]=/api/photon/v1/pages')
        ->assertNotFound();
});

it('rejects enabled testing endpoints without the per-run control token', function () {
    $token = enableTestingEndpoints();

    $this->post('/__testing/reset-database')->assertNotFound();
    $this->get('/__testing/request-counts?endpoint[]=/api/photon/v1/pages')->assertNotFound();
    $this->withHeader('X-E2E-Test-Token', 'wrong-'.$token)
        ->post('/__testing/profile-merge-strategies')
        ->assertNotFound();
});

it('keeps testing endpoints disabled in production even when flags are present', function () {
    $token = enableTestingEndpoints();
    app()->detectEnvironment(fn (): string => 'production');

    $this->withHeader('X-E2E-Test-Token', $token)
        ->post('/__testing/reset-database')
        ->assertNotFound();
});

it('refuses destructive database reset when the configured database is not disposable', function () {
    $token = enableTestingEndpoints();
    config()->set('database.default', 'pgsql');
    config()->set('database.connections.pgsql.host', 'postgres');
    config()->set('database.connections.pgsql.database', 'shared_local_database');
    config()->set('database.connections.pgsql.username', 'project_user');

    $this->withHeader('X-E2E-Test-Token', $token)
        ->post('/__testing/reset-database')
        ->assertConflict();
});

it('refuses write-heavy profile merge endpoint when the configured database is not disposable', function () {
    $token = enableTestingEndpoints();
    $before = WebsiteProfile::query()->count();
    $original = [
        'default' => config('database.default'),
        'host' => config('database.connections.pgsql.host'),
        'database' => config('database.connections.pgsql.database'),
        'username' => config('database.connections.pgsql.username'),
    ];

    config()->set('database.default', 'pgsql');
    config()->set('database.connections.pgsql.host', 'postgres');
    config()->set('database.connections.pgsql.database', 'shared_local_database');
    config()->set('database.connections.pgsql.username', 'project_user');

    $this->withHeader('X-E2E-Test-Token', $token)
        ->post('/__testing/profile-merge-strategies')
        ->assertConflict();

    config()->set('database.default', $original['default']);
    config()->set('database.connections.pgsql.host', $original['host']);
    config()->set('database.connections.pgsql.database', $original['database']);
    config()->set('database.connections.pgsql.username', $original['username']);

    expect(WebsiteProfile::query()->count())->toBe($before);
});

it('reports request budget counts from the laravel log when testing endpoints are enabled', function () {
    $token = enableTestingEndpoints();

    $logPath = storage_path('logs/laravel.log');
    File::ensureDirectoryExists(dirname($logPath));
    File::put($logPath, implode(PHP_EOL, [
        '[2026-04-21 10:00:00] local.INFO: GET /api/photon/v1/pages',
        '[2026-04-21 10:00:01] local.INFO: GET /api/photon/v1/pages',
        '[2026-04-21 10:00:02] local.INFO: GET /api/auth/v1/me',
    ]));

    $this->withHeader('X-E2E-Test-Token', $token)
        ->get('/__testing/request-counts?since=2026-04-21T09:59:59Z&endpoint[]=/api/photon/v1/pages&endpoint[]=/api/auth/v1/me')
        ->assertOk()
        ->assertJson([
            '/api/photon/v1/pages' => 2,
            '/api/auth/v1/me' => 1,
        ]);
});
