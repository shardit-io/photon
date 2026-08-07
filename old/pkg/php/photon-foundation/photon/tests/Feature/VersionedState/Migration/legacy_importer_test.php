<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Migration\LegacyDataImportedEvent;
use Init\Photon\VersionedState\Migration\LegacyImportAppend;
use Init\Photon\VersionedState\Migration\LegacyImportDefinition;
use Init\Photon\VersionedState\Migration\LegacyImporter;
use Init\Photon\VersionedState\Migration\LegacyImportSource;
use Init\Photon\VersionedState\Migration\LegacyRecordIdentity;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class LegacyImportFixtureRow extends Model
{
    protected $table = 'legacy_fixture_rows';

    protected $guarded = [];

    public $timestamps = false;
}

final class LegacyImportFixtureEvent extends LegacyDataImportedEvent
{
    public function __construct(
        public readonly string $aggregateId,
        public readonly string $title,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}

class LegacyImportFixtureCommand extends LegacyImporter
{
    protected $signature = 'fixtures:import-legacy {--source=csv} {--csv=}';

    protected $description = 'Import legacy fixture rows for migration tests.';

    protected function definition(): LegacyImportDefinition
    {
        return LegacyImportDefinition::make('fixtures.legacy_import')
            ->source(match ((string) $this->option('source')) {
                'eloquent' => LegacyImportSource::eloquent(
                    'legacy.fixture_rows',
                    LegacyImportFixtureRow::query()->orderBy('legacy_id'),
                ),
                'sql' => LegacyImportSource::sql(
                    'legacy.fixture_rows',
                    sql: 'select legacy_id, aggregate_id, title, created_at from legacy_fixture_rows order by legacy_id',
                ),
                default => LegacyImportSource::csv(
                    'legacy.fixture_rows',
                    path: (string) $this->option('csv'),
                ),
            })
            ->batchSize(2)
            ->progressEvery(1);
    }

    protected function mapRow(array $row): LegacyImportAppend
    {
        if (($row['title'] ?? null) === 'explode') {
            throw new LogicException('Fixture row intentionally failed.');
        }

        $identity = new LegacyRecordIdentity(
            'legacy.fixture_rows',
            (string) $row['legacy_id'],
        );
        $recordedAt = new DateTimeImmutable((string) $row['created_at']);

        return LegacyImportAppend::forEvent(
            aggregateType: 'legacy_fixture',
            aggregateId: (string) $row['aggregate_id'],
            identity: $identity,
            event: new LegacyImportFixtureEvent(
                aggregateId: (string) $row['aggregate_id'],
                title: (string) $row['title'],
                eventId: $this->eventIdFor($identity),
                metadata: $this->legacyMetadata($identity),
            ),
            effectiveAt: $recordedAt,
            recordedAt: $recordedAt,
        );
    }
}

final class LegacyImportFixtureBadIdentityCommand extends LegacyImportFixtureCommand
{
    protected $signature = 'fixtures:import-legacy:bad-identity {--source=eloquent} {--csv=}';

    protected function mapRow(array $row): LegacyImportAppend
    {
        $identity = new LegacyRecordIdentity(
            'legacy.fixture_rows',
            (string) $row['legacy_id'],
        );

        return LegacyImportAppend::forEvent(
            aggregateType: 'legacy_fixture',
            aggregateId: (string) $row['aggregate_id'],
            identity: $identity,
            event: new LegacyImportFixtureEvent(
                aggregateId: (string) $row['aggregate_id'],
                title: (string) $row['title'],
                eventId: 'wrong-event-id',
                metadata: $this->legacyMetadata($identity),
            ),
        );
    }
}

final class LegacyImportFixtureDuplicateDuringAppendCommand extends LegacyImportFixtureCommand
{
    protected $signature = 'fixtures:import-legacy:duplicate-race {--source=eloquent} {--csv=}';

    private bool $duplicated = false;

    protected function beforeAppend(LegacyImportAppend $append): void
    {
        if ($this->duplicated) {
            return;
        }

        $this->duplicated = true;

        app(EventStore::class)->append(
            $append->event,
            $append->aggregateType,
            $append->aggregateId,
            $append->expectedAggregateVersion,
            new AppendContext(
                effectiveAt: $append->effectiveAt,
                recordedAt: $append->recordedAt,
            ),
        );
    }
}

beforeEach(function (): void {
    Schema::create('legacy_fixture_rows', function (Blueprint $table): void {
        $table->string('legacy_id')->primary();
        $table->uuid('aggregate_id');
        $table->string('title');
        $table->timestamp('created_at', 6);
    });

    app(EventTypeRegistry::class)->register(LegacyImportFixtureEvent::class);
    Artisan::registerCommand(new LegacyImportFixtureCommand);
    Artisan::registerCommand(new LegacyImportFixtureBadIdentityCommand);
    Artisan::registerCommand(new LegacyImportFixtureDuplicateDuringAppendCommand);
});

afterEach(function (): void {
    Schema::dropIfExists('legacy_fixture_rows');
});

function seedLegacyFixtureRow(string $legacyId, string $aggregateId, string $title, string $createdAt): void
{
    DB::table('legacy_fixture_rows')->insert([
        'legacy_id' => $legacyId,
        'aggregate_id' => $aggregateId,
        'title' => $title,
        'created_at' => $createdAt,
    ]);
}

/**
 * @param  array<string, mixed>  $arguments
 * @return array{code:int,payload:array<string, mixed>}
 */
function runLegacyImportCommand(string $command, array $arguments): array
{
    /** @var Command $artisanCommand */
    $artisanCommand = Artisan::all()[$command];
    $tester = new CommandTester($artisanCommand);
    $code = $tester->execute($arguments, ['capture_stderr_separately' => false]);
    $payload = json_decode(trim($tester->getDisplay()), true, flags: JSON_THROW_ON_ERROR);

    return [
        'code' => $code,
        'payload' => is_array($payload) ? $payload : [],
    ];
}

function writeFixtureCsv(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'photon-legacy-import-');

    if ($path === false) {
        throw new RuntimeException('Failed to create a temporary CSV fixture.');
    }

    file_put_contents($path, $contents);

    return $path;
}

it('imports csv rows, records operation progress, and skips deterministic reruns', function (): void {
    $csv = writeFixtureCsv(implode("\n", [
        'legacy_id,aggregate_id,title,created_at',
        '1,0f31349c-996c-4920-93f0-1707ca275179,First,2026-05-16 08:00:00',
        '2,ab0713cd-c5c6-490d-a2d7-f611269323b0,Second,2026-05-16 08:05:00',
    ]));

    try {
        $firstRun = runLegacyImportCommand('fixtures:import-legacy', [
            '--source' => 'csv',
            '--csv' => $csv,
            '--batch' => 1,
            '--json' => true,
        ]);

        expect($firstRun['code'])->toBe(0)
            ->and($firstRun['payload'])->toMatchArray([
                'status' => 'completed',
                'counts' => [
                    'processed' => 2,
                    'imported' => 2,
                    'skipped' => 0,
                    'failed' => 0,
                ],
            ]);

        $operationRow = DB::table('operations')
            ->where('id', $firstRun['payload']['operationId'])
            ->first();

        expect($operationRow)->not->toBeNull()
            ->and($operationRow->status)->toBe('completed')
            ->and(json_decode((string) $operationRow->progress, true, flags: JSON_THROW_ON_ERROR))->toBe([
                'processed' => 2,
                'imported' => 2,
                'skipped' => 0,
                'failed' => 0,
            ]);

        /** @var array<string, mixed> $progressDetail */
        $progressDetail = json_decode((string) $operationRow->progress_detail, true, flags: JSON_THROW_ON_ERROR);

        expect($progressDetail['source']['type'] ?? null)->toBe('csv')
            ->and($progressDetail['source']['file'] ?? null)->toBe(basename($csv))
            ->and(isset($progressDetail['source']['path']))->toBeFalse()
            ->and($progressDetail['lastProcessedIdentity']['legacyRecordId'] ?? null)->toBe('2');

        expect(DB::table(EventStore::TABLE)->where('aggregate_type', 'legacy_fixture')->count())->toBe(2);

        $rerun = runLegacyImportCommand('fixtures:import-legacy', [
            '--source' => 'csv',
            '--csv' => $csv,
            '--json' => true,
        ]);

        expect($rerun['code'])->toBe(0)
            ->and($rerun['payload'])->toMatchArray([
                'status' => 'completed',
                'counts' => [
                    'processed' => 2,
                    'imported' => 0,
                    'skipped' => 2,
                    'failed' => 0,
                ],
            ]);
    } finally {
        unlink($csv);
    }
});

it('supports eloquent and sql source readers through the shared runtime', function (string $source): void {
    seedLegacyFixtureRow('1', '0f31349c-996c-4920-93f0-1707ca275179', 'First', '2026-05-16 09:00:00');
    seedLegacyFixtureRow('2', 'ab0713cd-c5c6-490d-a2d7-f611269323b0', 'Second', '2026-05-16 09:05:00');

    $result = runLegacyImportCommand('fixtures:import-legacy', [
        '--source' => $source,
        '--json' => true,
    ]);

    expect($result['code'])->toBe(0)
        ->and($result['payload']['status'])->toBe('completed')
        ->and($result['payload']['counts'])->toBe([
            'processed' => 2,
            'imported' => 2,
            'skipped' => 0,
            'failed' => 0,
        ]);
})->with(['eloquent', 'sql']);

it('records row-level failures without rolling back earlier imported rows', function (): void {
    seedLegacyFixtureRow('1', '0f31349c-996c-4920-93f0-1707ca275179', 'First', '2026-05-16 10:00:00');
    seedLegacyFixtureRow('2', 'ab0713cd-c5c6-490d-a2d7-f611269323b0', 'explode', '2026-05-16 10:05:00');
    seedLegacyFixtureRow('3', '69f11c2d-a0f2-4870-920d-f2b724908d0c', 'Third', '2026-05-16 10:10:00');

    $result = runLegacyImportCommand('fixtures:import-legacy', [
        '--source' => 'eloquent',
        '--json' => true,
    ]);

    expect($result['code'])->toBe(1)
        ->and($result['payload']['status'])->toBe('failed')
        ->and($result['payload']['counts'])->toBe([
            'processed' => 3,
            'imported' => 2,
            'skipped' => 0,
            'failed' => 1,
        ]);

    $operationRow = DB::table('operations')
        ->where('id', $result['payload']['operationId'])
        ->first();

    expect($operationRow)->not->toBeNull()
        ->and($operationRow->status)->toBe('failed')
        ->and($operationRow->failure_message)->toContain('1 failed row');

    /** @var array<string, mixed> $progressDetail */
    $progressDetail = json_decode((string) $operationRow->progress_detail, true, flags: JSON_THROW_ON_ERROR);

    expect($progressDetail['failureSamples'][0]['summary'] ?? null)->toBe('Fixture row intentionally failed.')
        ->and($progressDetail['failureSamples'][0]['identity'] ?? null)->toBeNull();

    expect(DB::table(EventStore::TABLE)->where('aggregate_type', 'legacy_fixture')->count())->toBe(2);
});

it('fails the operation when the source reader cannot open its input', function (): void {
    $result = runLegacyImportCommand('fixtures:import-legacy', [
        '--source' => 'csv',
        '--csv' => '/definitely/missing/fixtures.csv',
        '--json' => true,
    ]);

    expect($result['code'])->toBe(1)
        ->and($result['payload']['status'])->toBe('failed')
        ->and($result['payload']['counts'])->toBe([
            'processed' => 0,
            'imported' => 0,
            'skipped' => 0,
            'failed' => 0,
        ])
        ->and($result['payload']['error'] ?? null)->toContain('not readable');

    $operationRow = DB::table('operations')
        ->where('id', $result['payload']['operationId'])
        ->first();

    expect($operationRow)->not->toBeNull();

    /** @var array<string, mixed> $progressDetail */
    $progressDetail = json_decode((string) $operationRow->progress_detail, true, flags: JSON_THROW_ON_ERROR);

    expect($progressDetail['source']['file'] ?? null)->toBe('fixtures.csv')
        ->and(isset($progressDetail['source']['path']))->toBeFalse()
        ->and($progressDetail['sourceError']['code'] ?? null)->toBe('csv_source_unreadable')
        ->and($progressDetail['sourceError']['summary'] ?? null)->toBe('CSV source is not readable.')
        ->and((string) $operationRow->failure_message)->toBe('Legacy import source failed after 0 processed rows.');
});

it('rejects rows whose emitted event id does not match the deterministic legacy identity', function (): void {
    seedLegacyFixtureRow('1', '0f31349c-996c-4920-93f0-1707ca275179', 'First', '2026-05-16 11:00:00');

    $result = runLegacyImportCommand('fixtures:import-legacy:bad-identity', [
        '--source' => 'eloquent',
        '--json' => true,
    ]);

    expect($result['code'])->toBe(1)
        ->and($result['payload']['status'])->toBe('failed')
        ->and($result['payload']['counts'])->toBe([
            'processed' => 1,
            'imported' => 0,
            'skipped' => 0,
            'failed' => 1,
        ]);

    expect(DB::table(EventStore::TABLE)->where('aggregate_type', 'legacy_fixture')->count())->toBe(0);
});

it('treats duplicate deterministic event ids as skipped when another append wins first', function (): void {
    seedLegacyFixtureRow('1', '0f31349c-996c-4920-93f0-1707ca275179', 'First', '2026-05-16 12:00:00');

    $result = runLegacyImportCommand('fixtures:import-legacy:duplicate-race', [
        '--source' => 'eloquent',
        '--json' => true,
    ]);

    expect($result['code'])->toBe(0)
        ->and($result['payload']['status'])->toBe('completed')
        ->and($result['payload']['counts'])->toBe([
            'processed' => 1,
            'imported' => 0,
            'skipped' => 1,
            'failed' => 0,
        ]);

    expect(DB::table(EventStore::TABLE)->where('aggregate_type', 'legacy_fixture')->count())->toBe(1);
});

it('does not probe photon_events for every row before attempting the append', function (): void {
    $csv = writeFixtureCsv(implode("\n", [
        'legacy_id,aggregate_id,title,created_at',
        '1,0f31349c-996c-4920-93f0-1707ca275179,First,2026-05-16 13:00:00',
        '2,ab0713cd-c5c6-490d-a2d7-f611269323b0,Second,2026-05-16 13:05:00',
    ]));

    try {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $result = runLegacyImportCommand('fixtures:import-legacy', [
            '--source' => 'csv',
            '--csv' => $csv,
            '--json' => true,
        ]);

        expect($result['code'])->toBe(0);

        $eventIdExistenceQueries = array_values(array_filter(
            DB::getQueryLog(),
            static function (array $entry): bool {
                $query = strtolower((string) ($entry['query'] ?? ''));

                return str_contains($query, 'exists')
                    && str_contains($query, 'photon_events')
                    && str_contains($query, 'event_id');
            },
        ));

        expect($eventIdExistenceQueries)->toBe([]);
    } finally {
        DB::disableQueryLog();
        unlink($csv);
    }
});
