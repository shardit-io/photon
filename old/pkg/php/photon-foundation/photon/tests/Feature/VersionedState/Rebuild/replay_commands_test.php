<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Operations\BulkOperationCommand;
use Init\Photon\VersionedState\Operations\BulkOperationExecutor;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Rebuild\RebuildBatchResult;
use Init\Photon\VersionedState\Rebuild\RebuildDefinition;
use Init\Photon\VersionedState\Rebuild\RebuildRegistry;
use Init\Photon\VersionedState\Rebuild\SnapshotValidationMismatch;
use Init\Photon\VersionedState\Telemetry\InMemoryExporter;
use Init\Photon\VersionedState\Telemetry\Metrics;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class ReplayProbeItemCommand extends Command
{
    public function __construct(
        public readonly string $itemId,
    ) {
        parent::__construct();
    }
}

final class ReplayProbeItemHandler
{
    /** @var list<string> */
    public static array $handled = [];

    public function handle(ReplayProbeItemCommand $command): void
    {
        self::$handled[] = $command->itemId;
    }
}

final class ReplayProbeBulkCommand extends BulkOperationCommand
{
    public function operationKind(): string
    {
        return 'bulk.replay-probe';
    }

    public function reversibility(): \Init\Photon\VersionedState\Operations\Reversibility
    {
        return \Init\Photon\VersionedState\Operations\Reversibility::Irreversible;
    }

    public function operationParameters(): array
    {
        return ['batch' => 'replay-probe'];
    }

    public function items(): iterable
    {
        return ['alpha'];
    }

    public function itemKey(mixed $item): string
    {
        return (string) $item;
    }

    public function commandForItem(mixed $item): Command
    {
        return new ReplayProbeItemCommand((string) $item);
    }
}

class ReplayQueuedDefinition implements RebuildDefinition
{
    /** @var list<RebuildBatchResult> */
    public array $backfillResults = [];

    /** @var list<RebuildBatchResult> */
    public array $catchUpResults = [];

    /** @var list<SnapshotValidationMismatch> */
    public array $snapshotMismatches = [];

    public string $typeName = 'probe';

    public string $source = 'v1';

    /** @var list<string> */
    public array $targets = ['v2'];

    public function type(): string
    {
        return $this->typeName;
    }

    public function sourceTarget(): string
    {
        return $this->source;
    }

    public function supportedTargets(): array
    {
        return $this->targets;
    }

    public function currentLiveTarget(): string
    {
        return (string) (DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
            ->where('projection_type', $this->typeName)
            ->value('live_target') ?? $this->source);
    }

    public function prepare(string $target): void {}

    public function backfill(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        return array_shift($this->backfillResults)
            ?? new RebuildBatchResult(
                sourceHeadAppendOrder: 1,
                sourceHeadRecordedAt: new DateTimeImmutable('2026-05-15T00:00:00Z'),
                appliedAppendOrder: 1,
                appliedRecordedAt: new DateTimeImmutable('2026-05-15T00:00:00Z'),
                processedEvents: 1,
                caughtUp: true,
            );
    }

    public function catchUp(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        if ($this->catchUpResults === []) {
            return new RebuildBatchResult(
                sourceHeadAppendOrder: $afterAppendOrder,
                sourceHeadRecordedAt: new DateTimeImmutable('2026-05-15T00:00:00Z'),
                appliedAppendOrder: $afterAppendOrder,
                appliedRecordedAt: new DateTimeImmutable('2026-05-15T00:00:00Z'),
                processedEvents: 0,
                caughtUp: true,
            );
        }

        return array_shift($this->catchUpResults);
    }

    public function swap(string $fromTarget, string $toTarget): void {}

    public function validateSnapshots(int $limit): array
    {
        return array_slice($this->snapshotMismatches, 0, $limit);
    }
}

final class ReplaySlowCatchUpDefinition extends ReplayQueuedDefinition
{
    public function catchUp(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        usleep(1_100_000);

        return new RebuildBatchResult(
            sourceHeadAppendOrder: 2,
            sourceHeadRecordedAt: new DateTimeImmutable('2026-05-15T00:00:02Z'),
            appliedAppendOrder: 1,
            appliedRecordedAt: new DateTimeImmutable('2026-05-15T00:00:01Z'),
            processedEvents: 1,
            caughtUp: false,
        );
    }
}

beforeEach(function (): void {
    ReplayProbeItemHandler::$handled = [];
    app(CommandBus::class)->register(ReplayProbeItemCommand::class, ReplayProbeItemHandler::class);
});

it('rejects unknown rebuild types before durable rows are written', function (): void {
    $beforeOperations = DB::table('operations')->count();
    $beforeRebuilds = DB::table(OperationalGuards::TABLE)->count();

    $this->artisan('photon:replay', [
        'type' => 'missing',
        '--target' => 'v2',
        '--json' => true,
    ])->assertFailed();

    expect(DB::table('operations')->count())->toBe($beforeOperations)
        ->and(DB::table(OperationalGuards::TABLE)->count())->toBe($beforeRebuilds);
});

it('aborts catch-up when lag stops decreasing and persists the alarm reason', function (): void {
    config()->set('photon.versioned_state.rebuild.stalled_iterations', 2);
    app()->forgetInstance(OperationalGuards::class);

    $definition = new ReplayQueuedDefinition;
    $definition->backfillResults = [
        new RebuildBatchResult(
            sourceHeadAppendOrder: 10,
            sourceHeadRecordedAt: new DateTimeImmutable('2026-05-15T00:00:10Z'),
            appliedAppendOrder: 8,
            appliedRecordedAt: new DateTimeImmutable('2026-05-15T00:00:08Z'),
            processedEvents: 8,
            caughtUp: false,
        ),
    ];
    $definition->catchUpResults = [
        new RebuildBatchResult(10, new DateTimeImmutable('2026-05-15T00:00:10Z'), 9, new DateTimeImmutable('2026-05-15T00:00:09Z'), 1, false),
        new RebuildBatchResult(10, new DateTimeImmutable('2026-05-15T00:00:10Z'), 9, new DateTimeImmutable('2026-05-15T00:00:09Z'), 0, false),
        new RebuildBatchResult(10, new DateTimeImmutable('2026-05-15T00:00:10Z'), 9, new DateTimeImmutable('2026-05-15T00:00:09Z'), 0, false),
    ];

    app(RebuildRegistry::class)->register($definition);

    $this->artisan('photon:replay', [
        'type' => 'probe',
        '--target' => 'v2',
        '--json' => true,
    ])->assertExitCode(0);

    $operationId = (string) DB::table(OperationalGuards::TABLE)->value('rebuild_operation_id');

    $this->artisan('photon:replay:catch-up', [
        'operation' => $operationId,
        '--json' => true,
    ])->assertFailed();

    $state = DB::table(OperationalGuards::TABLE)->where('rebuild_operation_id', $operationId)->first();

    expect((string) $state->phase)->toBe(OperationalGuards::PHASE_ALARMED)
        ->and((string) $state->alarm_reason)->toContain('stopped decreasing');
});

it('aborts catch-up when the max duration is exceeded', function (): void {
    config()->set('photon.versioned_state.rebuild.max_duration_seconds', 0);
    app()->forgetInstance(OperationalGuards::class);

    $definition = new ReplaySlowCatchUpDefinition;

    app(RebuildRegistry::class)->register($definition);

    $this->artisan('photon:replay', [
        'type' => 'probe',
        '--target' => 'v2',
        '--json' => true,
    ])->assertExitCode(0);

    $operationId = (string) DB::table(OperationalGuards::TABLE)->value('rebuild_operation_id');

    $this->artisan('photon:replay:catch-up', [
        'operation' => $operationId,
        '--json' => true,
    ])->assertFailed();

    $state = DB::table(OperationalGuards::TABLE)->where('rebuild_operation_id', $operationId)->first();

    expect((string) $state->alarm_reason)->toContain('maximum duration');
});

it('refuses swap when the latest lag sample is stale', function (): void {
    config()->set('photon.versioned_state.rebuild.lag_sample_ttl_seconds', 1);
    app()->forgetInstance(OperationalGuards::class);

    $definition = new ReplayQueuedDefinition;
    app(RebuildRegistry::class)->register($definition);

    $this->artisan('photon:replay', [
        'type' => 'probe',
        '--target' => 'v2',
        '--json' => true,
    ])->assertExitCode(0);

    $operationId = (string) DB::table(OperationalGuards::TABLE)->value('rebuild_operation_id');

    DB::table(OperationalGuards::TABLE)
        ->where('rebuild_operation_id', $operationId)
        ->update([
            'lag_sampled_at' => '2020-01-01 00:00:00.000000',
        ]);

    $this->artisan('photon:replay:swap', [
        'operation' => $operationId,
        '--json' => true,
    ])->assertFailed();
});

it('swaps and rolls back the live target through the existing operation reverter flow', function (): void {
    $definition = new ReplayQueuedDefinition;
    app(RebuildRegistry::class)->register($definition);

    $exporter = new InMemoryExporter;
    app()->instance(Metrics::class, $exporter);

    $this->artisan('photon:replay', [
        'type' => 'probe',
        '--target' => 'v2',
        '--json' => true,
    ])->assertExitCode(0);

    $operationId = (string) DB::table(OperationalGuards::TABLE)->value('rebuild_operation_id');

    $this->artisan('photon:replay:swap', [
        'operation' => $operationId,
        '--json' => true,
    ])->assertExitCode(0);

    $swapOperationId = (string) DB::table(OperationalGuards::TABLE)->value('swap_operation_id');

    expect(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)->where('projection_type', 'probe')->value('live_target'))->toBe('v2')
        ->and($exporter->gaugeValue('photon.projection.lag', [
            'phase' => OperationalGuards::PHASE_CAUGHT_UP,
            'projection_type' => 'probe',
            'rebuild_operation_id' => $operationId,
            'target' => 'v2',
        ]))->toBe(0.0);

    $this->artisan('photon:replay:rollback', [
        'operation' => $swapOperationId,
        '--json' => true,
    ])->assertExitCode(0);

    expect(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)->where('projection_type', 'probe')->value('live_target'))->toBe('v1')
        ->and(DB::table(OperationalGuards::TABLE)->where('rebuild_operation_id', $operationId)->value('phase'))->toBe(OperationalGuards::PHASE_ROLLED_BACK);
});

it('persists snapshot validation mismatches durably', function (): void {
    $definition = new ReplayQueuedDefinition;
    $definition->snapshotMismatches = [
        new SnapshotValidationMismatch(
            subjectType: 'aggregate',
            subjectId: 'post-1',
            snapshotHash: 'aaa',
            replayHash: 'bbb',
            details: ['field' => 'title'],
        ),
    ];

    app(RebuildRegistry::class)->register($definition);

    $this->artisan('photon:replay:validate-snapshots', [
        '--json' => true,
    ])->assertFailed();

    $row = DB::table(OperationalGuards::SNAPSHOT_MISMATCHES_TABLE)->where('projection_type', 'probe')->first();

    expect($row)->not->toBeNull()
        ->and((string) $row->subject_id)->toBe('post-1');
});

it('blocks command-driven bulk operations while a rebuild lease is active', function (): void {
    $definition = new ReplayQueuedDefinition;
    $definition->backfillResults = [
        new RebuildBatchResult(
            sourceHeadAppendOrder: 2,
            sourceHeadRecordedAt: new DateTimeImmutable('2026-05-15T00:00:02Z'),
            appliedAppendOrder: 1,
            appliedRecordedAt: new DateTimeImmutable('2026-05-15T00:00:01Z'),
            processedEvents: 1,
            caughtUp: false,
        ),
    ];

    app(RebuildRegistry::class)->register($definition);

    $this->artisan('photon:replay', [
        'type' => 'probe',
        '--target' => 'v2',
        '--json' => true,
    ])->assertExitCode(0);

    expect(fn () => app(BulkOperationExecutor::class)->run(
        new ReplayProbeBulkCommand,
        new WorkflowContext('corr-bulk', 'cmd-bulk', actor: 'Admin:user-1|Casey'),
    ))->toThrow(\LogicException::class, 'Bulk operations are throttled');

    expect(ReplayProbeItemHandler::$handled)->toBe([]);
});
