<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Rebuild\RebuildBatchResult;
use Init\Photon\VersionedState\Rebuild\RebuildDefinition;
use Init\Photon\VersionedState\Rebuild\RebuildRegistry;

require __DIR__.'/../../../vendor/autoload.php';

abstract class ScriptReplayCatchUpLeaseCleanupDefinition implements RebuildDefinition
{
    public function __construct(
        private readonly string $type,
    ) {}

    public function type(): string
    {
        return $this->type;
    }

    public function sourceTarget(): string
    {
        return 'v1';
    }

    public function supportedTargets(): array
    {
        return ['v2'];
    }

    public function currentLiveTarget(): string
    {
        return 'v1';
    }

    public function prepare(string $target): void {}

    public function backfill(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        return new RebuildBatchResult(
            sourceHeadAppendOrder: 10,
            sourceHeadRecordedAt: new DateTimeImmutable('2026-05-15T00:00:10Z'),
            appliedAppendOrder: 8,
            appliedRecordedAt: new DateTimeImmutable('2026-05-15T00:00:08Z'),
            processedEvents: 1,
            caughtUp: false,
        );
    }

    public function swap(string $fromTarget, string $toTarget): void {}

    public function validateSnapshots(int $limit): array
    {
        return [];
    }
}

final class ScriptSuccessfulReplayCatchUpLeaseCleanupDefinition extends ScriptReplayCatchUpLeaseCleanupDefinition
{
    public function catchUp(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        return new RebuildBatchResult(
            sourceHeadAppendOrder: 10,
            sourceHeadRecordedAt: new DateTimeImmutable('2026-05-15T00:00:10Z'),
            appliedAppendOrder: 10,
            appliedRecordedAt: new DateTimeImmutable('2026-05-15T00:00:10Z'),
            processedEvents: 2,
            caughtUp: true,
        );
    }
}

final class ScriptStalledReplayCatchUpLeaseCleanupDefinition extends ScriptReplayCatchUpLeaseCleanupDefinition
{
    public function catchUp(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        return new RebuildBatchResult(
            sourceHeadAppendOrder: 10,
            sourceHeadRecordedAt: new DateTimeImmutable('2026-05-15T00:00:10Z'),
            appliedAppendOrder: 9,
            appliedRecordedAt: new DateTimeImmutable('2026-05-15T00:00:09Z'),
            processedEvents: 0,
            caughtUp: false,
        );
    }
}

final class ScriptThrowingReplayCatchUpLeaseCleanupDefinition extends ScriptReplayCatchUpLeaseCleanupDefinition
{
    public function catchUp(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        throw new RuntimeException('unexpected catch-up failure');
    }
}

final class ScriptSlowReplayCatchUpLeaseCleanupDefinition extends ScriptReplayCatchUpLeaseCleanupDefinition
{
    public function catchUp(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        usleep(1_100_000);

        return new RebuildBatchResult(
            sourceHeadAppendOrder: 10,
            sourceHeadRecordedAt: new DateTimeImmutable('2026-05-15T00:00:10Z'),
            appliedAppendOrder: 9,
            appliedRecordedAt: new DateTimeImmutable('2026-05-15T00:00:09Z'),
            processedEvents: 1,
            caughtUp: false,
        );
    }
}

function tempDatabaseConfig(): array
{
    return [
        'host' => getenv('TEST_DB_HOST') ?: 'postgres_test',
        'port' => getenv('TEST_DB_PORT') ?: '5432',
        'username' => getenv('TEST_DB_USERNAME') ?: 'project_user',
        'password' => getenv('TEST_DB_PASSWORD') ?: 'secret',
        'maintenance_db' => getenv('TEST_DB_MAINTENANCE_DATABASE') ?: 'postgres',
        'database' => 'photon_replay_'.strtolower(Str::random(12)),
    ];
}

function maintenancePdo(array $config): PDO
{
    $dsn = sprintf(
        'pgsql:host=%s;port=%s;dbname=%s',
        $config['host'],
        $config['port'],
        $config['maintenance_db'],
    );

    return new PDO(
        $dsn,
        $config['username'],
        $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

function createTemporaryDatabase(array $config): void
{
    $pdo = maintenancePdo($config);
    $pdo->exec(sprintf('CREATE DATABASE "%s"', str_replace('"', '""', $config['database'])));
}

function dropTemporaryDatabase(array $config): void
{
    $pdo = maintenancePdo($config);
    $quoted = str_replace("'", "''", $config['database']);
    $pdo->exec(
        "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '{$quoted}' AND pid <> pg_backend_pid()",
    );
    $pdo->exec(sprintf('DROP DATABASE IF EXISTS "%s"', str_replace('"', '""', $config['database'])));
}

function clearTestingBootstrapCaches(): void
{
    foreach ([
        'bootstrap/cache/testing-config.php',
        'bootstrap/cache/testing-events.php',
        'bootstrap/cache/testing-packages.php',
        'bootstrap/cache/testing-routes.php',
        'bootstrap/cache/testing-services.php',
    ] as $relativePath) {
        $path = __DIR__.'/../../../'.$relativePath;

        if (is_file($path)) {
            @unlink($path);
        }
    }
}

function ensureLocalEnvironmentFile(): void
{
    $appRoot = __DIR__.'/../../../';
    $envPath = $appRoot.'.env';
    $examplePath = $appRoot.'.env.example';

    if (! is_file($envPath) && is_file($examplePath)) {
        copy($examplePath, $envPath);
    }
}

function bootstrapApplication(array $config): Application
{
    clearTestingBootstrapCaches();
    ensureLocalEnvironmentFile();

    foreach ([
        'DB_CONNECTION' => 'pgsql',
        'DB_HOST' => $config['host'],
        'DB_PORT' => $config['port'],
        'DB_DATABASE' => $config['database'],
        'DB_USERNAME' => $config['username'],
        'DB_PASSWORD' => $config['password'],
        'TEST_DB_HOST' => $config['host'],
        'TEST_DB_PORT' => $config['port'],
        'TEST_DB_DATABASE' => $config['database'],
        'TEST_DB_USERNAME' => $config['username'],
        'TEST_DB_PASSWORD' => $config['password'],
    ] as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }

    /** @var Application $app */
    $app = require __DIR__.'/../../../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    $app['config']->set('database.default', 'pgsql');
    $app['config']->set('database.connections.pgsql.url', null);
    $app['config']->set('database.connections.pgsql.host', $config['host']);
    $app['config']->set('database.connections.pgsql.port', $config['port']);
    $app['config']->set('database.connections.pgsql.database', $config['database']);
    $app['config']->set('database.connections.pgsql.username', $config['username']);
    $app['config']->set('database.connections.pgsql.password', $config['password']);
    $app['config']->set('cache.default', 'array');
    $app['config']->set('session.driver', 'array');
    $app['config']->set('queue.default', 'sync');
    $app['config']->set('mail.default', 'array');
    $app['config']->set('translatable.use_fallback', true);

    DB::disconnect('pgsql');
    DB::purge('pgsql');
    DB::setDefaultConnection('pgsql');

    return $app;
}

function createRebuild(RebuildDefinition $definition): string
{
    $operationId = (string) Str::uuid7();

    app(RebuildRegistry::class)->register($definition);
    app(OperationalGuards::class)->create(
        $operationId,
        $definition->type(),
        $definition->sourceTarget(),
        'v2',
    );

    return $operationId;
}

function rebuildState(string $operationId): object
{
    return DB::table(OperationalGuards::TABLE)
        ->where('rebuild_operation_id', $operationId)
        ->first();
}

function advisoryLockPdo(array $config): PDO
{
    $dsn = sprintf(
        'pgsql:host=%s;port=%s;dbname=%s',
        $config['host'],
        $config['port'],
        $config['database'],
    );

    return new PDO(
        $dsn,
        $config['username'],
        $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

$config = tempDatabaseConfig();
$app = null;

try {
    createTemporaryDatabase($config);
    $app = bootstrapApplication($config);
    Artisan::call('migrate:fresh', ['--force' => true]);

    config()->set('photon.versioned_state.rebuild.stalled_iterations', 2);
    config()->set('photon.versioned_state.rebuild.max_duration_seconds', 600);
    app()->forgetInstance(OperationalGuards::class);

    $results = [];

    $successOperationId = createRebuild(new ScriptSuccessfulReplayCatchUpLeaseCleanupDefinition('lease-cleanup-success'));
    $results['success_exit'] = Artisan::call('photon:replay:catch-up', [
        'operation' => $successOperationId,
        '--json' => true,
    ]);
    $successState = rebuildState($successOperationId);
    $results['success_phase'] = $successState->phase;
    $results['success_lease_owner'] = $successState->lease_owner;
    $results['success_lease_expires_at'] = $successState->lease_expires_at;

    $stalledOperationId = createRebuild(new ScriptStalledReplayCatchUpLeaseCleanupDefinition('lease-cleanup-stalled'));
    $results['stalled_exit'] = Artisan::call('photon:replay:catch-up', [
        'operation' => $stalledOperationId,
        '--json' => true,
    ]);
    $stalledState = rebuildState($stalledOperationId);
    $results['stalled_phase'] = $stalledState->phase;
    $results['stalled_alarm_reason'] = $stalledState->alarm_reason;
    $results['stalled_lease_owner'] = $stalledState->lease_owner;
    $results['stalled_lease_expires_at'] = $stalledState->lease_expires_at;

    $throwingOperationId = createRebuild(new ScriptThrowingReplayCatchUpLeaseCleanupDefinition('lease-cleanup-throwing'));
    $results['throwing_exit'] = Artisan::call('photon:replay:catch-up', [
        'operation' => $throwingOperationId,
        '--json' => true,
    ]);
    $throwingState = rebuildState($throwingOperationId);
    $results['throwing_phase'] = $throwingState->phase;
    $results['throwing_lease_owner'] = $throwingState->lease_owner;
    $results['throwing_lease_expires_at'] = $throwingState->lease_expires_at;

    $firstOperationId = createRebuild(new ScriptSuccessfulReplayCatchUpLeaseCleanupDefinition('lease-cleanup-lock-a'));
    $secondOperationId = createRebuild(new ScriptSuccessfulReplayCatchUpLeaseCleanupDefinition('lease-cleanup-lock-b'));
    $pdo = advisoryLockPdo($config);
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT pg_advisory_xact_lock(?, ?)');
    $stmt->execute([
        OperationalGuards::THROTTLE_LEASE_LOCK_NAMESPACE,
        OperationalGuards::THROTTLE_LEASE_LOCK_KEY,
    ]);
    $mutexException = null;

    try {
        $guards = app(OperationalGuards::class);
        $guards->acquireThrottleLease($secondOperationId, 'lease-cleanup-second');
    } catch (LogicException $exception) {
        $mutexException = $exception;
    } finally {
        $pdo->rollBack();
    }

    $firstState = rebuildState($firstOperationId);
    $secondState = rebuildState($secondOperationId);
    $results['mutex_exception_class'] = $mutexException ? get_class($mutexException) : null;
    $results['mutex_exception_message'] = $mutexException?->getMessage();
    $results['mutex_first_lease_owner'] = $firstState->lease_owner;
    $results['mutex_second_lease_owner'] = $secondState->lease_owner;

    config()->set('database.connections.lease-cleanup-sqlite', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ]);
    app('db')->purge('lease-cleanup-sqlite');
    $sqliteGuards = new OperationalGuards(
        DB::connection('lease-cleanup-sqlite'),
        [],
    );
    $driverException = null;

    try {
        $sqliteGuards->acquireThrottleLease('ignored-operation', 'ignored-owner');
    } catch (LogicException $exception) {
        $driverException = $exception;
    }

    $results['driver_exception_class'] = $driverException ? get_class($driverException) : null;
    $results['driver_exception_message'] = $driverException?->getMessage();

    config()->set('photon.versioned_state.rebuild.max_duration_seconds', 0);
    app()->forgetInstance(OperationalGuards::class);
    $durationOperationId = createRebuild(new ScriptSlowReplayCatchUpLeaseCleanupDefinition('lease-cleanup-duration'));
    $results['duration_exit'] = Artisan::call('photon:replay:catch-up', [
        'operation' => $durationOperationId,
        '--json' => true,
    ]);
    $durationState = rebuildState($durationOperationId);
    $results['duration_phase'] = $durationState->phase;
    $results['duration_alarm_reason'] = $durationState->alarm_reason;
    $results['duration_lease_owner'] = $durationState->lease_owner;
    $results['duration_lease_expires_at'] = $durationState->lease_expires_at;

    echo json_encode($results, JSON_THROW_ON_ERROR);
} finally {
    if ($app instanceof Application) {
        DB::disconnect('pgsql');
        DB::purge('pgsql');
    }

    dropTemporaryDatabase($config);
}
