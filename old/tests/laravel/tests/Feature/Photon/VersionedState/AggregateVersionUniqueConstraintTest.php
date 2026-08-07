<?php

declare(strict_types=1);

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\CorrectionEvent;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;

const FIXTURE_AGGREGATE_TYPE = 'fixture.profile';

final class AggregateVersionFixtureCreated extends Event
{
    public function __construct(
        public string $aggregateId,
        public string $name,
    ) {
        parent::__construct();
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}

final class AggregateVersionFixtureRenamed extends Event
{
    public function __construct(
        public string $aggregateId,
        public string $name,
    ) {
        parent::__construct();
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}

final class AggregateVersionFixtureCorrected extends CorrectionEvent
{
    public function __construct(
        public string $name,
    ) {
        parent::__construct();
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}

beforeEach(function (): void {
    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(AggregateVersionFixtureCreated::class);
    $types->register(AggregateVersionFixtureRenamed::class);
    $types->register(AggregateVersionFixtureCorrected::class);
});

/**
 * @return array<string, mixed>
 */
function basePhotonEventRow(string $aggregateId, int $version, bool $bumps): array
{
    $recordedAt = now()->startOfMonth()->addDay()->setTime(0, 0);

    return [
        'event_id' => (string) Str::uuid7(),
        'aggregate_type' => FIXTURE_AGGREGATE_TYPE,
        'aggregate_id' => $aggregateId,
        'aggregate_version' => $version,
        'event_type' => 'fixture.unique',
        'schema_version' => 1,
        'payload' => json_encode(['ok' => true]),
        'metadata' => json_encode([]),
        'parent_event_id' => null,
        'release_id' => null,
        'operation_id' => null,
        'correlation_id' => null,
        'effective_at' => $recordedAt,
        'recorded_at' => $recordedAt,
        'bumps_aggregate_version' => $bumps,
    ];
}

/**
 * @return array<string, mixed>
 */
function basePhotonGuardRow(string $aggregateId, int $version, bool $bumps, int $appendOrder): array
{
    return [
        'event_id' => (string) Str::uuid7(),
        'append_order' => $appendOrder,
        'bumps_aggregate_version' => $bumps,
        'guard_aggregate_type' => $bumps ? FIXTURE_AGGREGATE_TYPE : null,
        'guard_aggregate_id' => $bumps ? $aggregateId : null,
        'guard_aggregate_version' => $bumps ? $version : null,
        'created_at' => now(),
        'updated_at' => now(),
    ];
}

it('rejects a duplicate version-bumping guard row at the schema level via the aggregate guard UNIQUE index', function (): void {
    $aggregateId = (string) Str::uuid7();

    DB::table('photon_event_write_guards')->insert(basePhotonGuardRow($aggregateId, 1, true, 1));

    // Wrap the failing insert in its own savepoint (DB::transaction inside a
    // RefreshDatabase outer tx → SAVEPOINT) so the violation rolls back only
    // that savepoint and leaves the outer test-wrapping tx usable for the
    // post-condition count query.
    $threw = false;
    try {
        DB::transaction(function () use ($aggregateId): void {
            DB::table('photon_event_write_guards')->insert(basePhotonGuardRow($aggregateId, 1, true, 2));
        });
    } catch (UniqueConstraintViolationException $e) {
        $threw = true;
        expect($e->getMessage())->toContain('photon_event_write_guards_aggregate_unique');
    }
    expect($threw)->toBeTrue();

    expect(DB::table('photon_event_write_guards')->where('guard_aggregate_id', $aggregateId)->count())->toBe(1);
});

it('allows multiple non-version-bumping guard rows to coexist with the same aggregate version', function (): void {
    $aggregateId = (string) Str::uuid7();

    DB::table('photon_event_write_guards')->insert(basePhotonGuardRow($aggregateId, 1, true, 10));
    DB::table('photon_event_write_guards')->insert(basePhotonGuardRow($aggregateId, 1, false, 11));
    DB::table('photon_event_write_guards')->insert(basePhotonGuardRow($aggregateId, 1, false, 12));

    expect(DB::table('photon_event_write_guards')->where('append_order', '>=', 10)->count())->toBe(3);
});

it('EventStore::append populates bumps_aggregate_version: true for regular events, false for DoesNotIncrementAggregateVersion events', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $aggregateId = (string) Str::uuid7();

    $store->append(new AggregateVersionFixtureCreated($aggregateId, 'Ada'), FIXTURE_AGGREGATE_TYPE, $aggregateId, expectedAggregateVersion: 0);
    $store->append(new AggregateVersionFixtureRenamed($aggregateId, 'Ada L.'), FIXTURE_AGGREGATE_TYPE, $aggregateId, expectedAggregateVersion: 1);
    $store->append(new AggregateVersionFixtureCorrected('Ada Lovelace'), FIXTURE_AGGREGATE_TYPE, $aggregateId, expectedAggregateVersion: 2);

    $rows = DB::table('photon_events')
        ->where('aggregate_id', $aggregateId)
        ->orderBy('recorded_at')
        ->orderBy('event_id')
        ->get(['event_type', 'aggregate_version', 'bumps_aggregate_version']);

    expect($rows)->toHaveCount(3)
        ->and((bool) $rows[0]->bumps_aggregate_version)->toBeTrue()
        ->and((int) $rows[0]->aggregate_version)->toBe(1)
        ->and((bool) $rows[1]->bumps_aggregate_version)->toBeTrue()
        ->and((int) $rows[1]->aggregate_version)->toBe(2)
        ->and((bool) $rows[2]->bumps_aggregate_version)->toBeFalse()
        ->and((int) $rows[2]->aggregate_version)->toBe(2);
});
