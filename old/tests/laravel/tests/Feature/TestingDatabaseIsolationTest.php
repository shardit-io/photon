<?php

use Symfony\Component\Process\Process;
use Tests\Support\IsolatedJsonScriptRunner;
use Tests\Support\TestingDatabaseScope;

it('uses dedicated test postgres connection', function () {
    expect(config('database.default'))->toBe('pgsql');
    expect(config('database.connections.pgsql.host'))->toBe('postgres_test');
    expect(config('database.connections.pgsql.database'))->toBe('laravel_test_db');
    expect((string) config('database.connections.pgsql.search_path'))->toStartWith('photon_test_');
});

it('boots artisan test against the dedicated testing database even when ambient cli env points at e2e', function () {
    $payload = IsolatedJsonScriptRunner::run(
        'tests/Support/testing_database_bootstrap_probe.php',
        [
            'APP_ENV' => 'local',
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => 'postgres',
            'DB_PORT' => '5432',
            'DB_DATABASE' => 'photon_e2e_db',
            'DB_USERNAME' => 'project_user',
            'DB_PASSWORD' => 'secret',
        ],
    );

    expect($payload['env'])->toBe('testing')
        ->and($payload['host'])->toBe('postgres_test')
        ->and($payload['database'])->toBe('laravel_test_db')
        ->and($payload['schema'])->toStartWith('photon_test_')
        ->and($payload['db_schema'])->toBe($payload['schema'])
        ->and($payload['test_db_schema'])->toBe($payload['schema'])
        ->and($payload['scope_token'])->not->toBeNull();
});

it('lets concurrent migrate fresh processes complete on distinct testing schemas', function () {
    $first = spawnIsolatedTestingMigrationProcess('concurrency_a');
    $second = spawnIsolatedTestingMigrationProcess('concurrency_b');

    $first->start();
    $second->start();

    $firstExit = $first->wait();
    $secondExit = $second->wait();

    expect($firstExit)->toBe(0, $first->getErrorOutput().$first->getOutput())
        ->and($secondExit)->toBe(0, $second->getErrorOutput().$second->getOutput());
});

function spawnIsolatedTestingMigrationProcess(string $token): Process
{
    $process = new Process(
        ['php', 'artisan', 'migrate:fresh', '--env=testing', '--force'],
        base_path(),
        TestingDatabaseScope::subprocessEnvironment(['PHOTON_TEST_SCOPE_TOKEN' => $token]),
    );
    $process->setTimeout(180);

    return $process;
}
