<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Profile\Events\ProfileCreated;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Async\PartitionManager;
use Init\Photon\VersionedState\Async\PartitionMonth;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;

beforeEach(function (): void {
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
});

function ensureAppRotationFixtureMonth(DateTimeImmutable $recordedAt): void
{
    if (DB::connection()->getDriverName() !== 'pgsql') {
        return;
    }

    $month = PartitionMonth::fromDateTime($recordedAt);
    $table = sprintf('photon_events_%s', str_replace('-', '_', $month->key));

    DB::statement(sprintf(
        "CREATE TABLE IF NOT EXISTS %s PARTITION OF photon_events FOR VALUES FROM ('%s') TO ('%s')",
        $table,
        $month->startsAt->format('Y-m-d H:i:s'),
        $month->endsAtExclusive->format('Y-m-d H:i:s'),
    ));
}

it('smokes the package-owned partition rotation path from the app boundary', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $monthAnchor = new DateTimeImmutable('first day of this month 00:00:00 UTC');
    $lastMonth = $monthAnchor->sub(new DateInterval('P1M'))->setTime(8, 0);
    $currentMonth = $monthAnchor->setTime(9, 0);
    $lastMonthProfileId = (string) Str::uuid7();
    $currentMonthProfileId = (string) Str::uuid7();

    ensureAppRotationFixtureMonth($lastMonth);
    ensureAppRotationFixtureMonth($currentMonth);

    $store->append(
        new ProfileCreated(
            profileId: $lastMonthProfileId,
            key: 'last-month-a',
            name: 'Last month A',
            source: ['type' => 'blank'],
            meta: [],
            actor: ['type' => 'system', 'id' => 'partition-rotation-test'],
            revisionId: (string) Str::uuid7(),
            tree: ['root' => []],
            treeHash: hash('sha256', 'last-month-a'),
            activate: false,
        ),
        'profile',
        $lastMonthProfileId,
        0,
        new AppendContext(effectiveAt: $lastMonth, recordedAt: $lastMonth),
    );
    $store->append(
        new ProfileCreated(
            profileId: $currentMonthProfileId,
            key: 'current-month-a',
            name: 'Current month A',
            source: ['type' => 'blank'],
            meta: [],
            actor: ['type' => 'system', 'id' => 'partition-rotation-test'],
            revisionId: (string) Str::uuid7(),
            tree: ['root' => []],
            treeHash: hash('sha256', 'current-month-a'),
            activate: false,
        ),
        'profile',
        $currentMonthProfileId,
        0,
        new AppendContext(effectiveAt: $currentMonth, recordedAt: $currentMonth),
    );
    $lastMonthAppendOrder = (int) DB::table('photon_events')
        ->where('aggregate_type', 'profile')
        ->where('aggregate_id', $lastMonthProfileId)
        ->value('append_order');
    $currentMonthAppendOrder = (int) DB::table('photon_events')
        ->where('aggregate_type', 'profile')
        ->where('aggregate_id', $currentMonthProfileId)
        ->value('append_order');

    $result = app(PartitionManager::class)->rotate(archiveDeferred: true);
    $lastMonthPartition = DB::table('photon_event_partitions')
        ->where('partition_key', PartitionMonth::fromDateTime($lastMonth)->key)
        ->first(['state', 'row_count', 'min_append_order', 'max_append_order']);
    $currentMonthPartition = DB::table('photon_event_partitions')
        ->where('partition_key', PartitionMonth::fromDateTime($currentMonth)->key)
        ->first(['state', 'row_count', 'min_append_order', 'max_append_order']);

    expect($result->failures)->toBe([])
        ->and((string) ($lastMonthPartition->state ?? null))->toBe(PartitionManager::STATE_HOT)
        ->and((int) ($lastMonthPartition->row_count ?? 0))->toBe(1)
        ->and((int) ($lastMonthPartition->min_append_order ?? 0))->toBe($lastMonthAppendOrder)
        ->and((int) ($lastMonthPartition->max_append_order ?? 0))->toBe($lastMonthAppendOrder)
        ->and((string) ($currentMonthPartition->state ?? null))->toBe(PartitionManager::STATE_HOT)
        ->and((int) ($currentMonthPartition->row_count ?? 0))->toBe(1)
        ->and((int) ($currentMonthPartition->min_append_order ?? 0))->toBe($currentMonthAppendOrder)
        ->and((int) ($currentMonthPartition->max_append_order ?? 0))->toBe($currentMonthAppendOrder)
        ->and($currentMonthAppendOrder)->toBe($lastMonthAppendOrder + 1);
});
