<?php

declare(strict_types=1);

use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Filament\Debug\CorrelationTreeViewer;
use Init\Photon\Filament\Debug\EventStreamViewer;
use Init\Photon\Filament\Debug\PerformanceDashboards;
use Init\Photon\Filament\Debug\ProjectorInspector;
use Init\Photon\Filament\Debug\ReplaySimulator;
use Init\Photon\Filament\Debug\SagaInspector;
use Init\Photon\Filament\RootPlugin;
use Init\Photon\Profile\Rebuild\ProfileProjectionRebuildDefinition;
use Init\Photon\VersionedState\Operations\OperationView;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Sagas\SagaLifecycleStore;
use Init\Photon\VersionedState\Telemetry\BudgetArtifactStore;

uses(RefreshDatabase::class);

function bindDebugAuthorizer(array $allowed): void
{
    app()->bind(PhotonAuthorizer::class, static fn (): PhotonAuthorizer => new class($allowed) implements PhotonAuthorizer
    {
        /**
         * @param  array<string, bool>  $allowed
         */
        public function __construct(private readonly array $allowed) {}

        public function canManage(Request $request, string $documentKey): bool
        {
            return $this->allowed[$documentKey] ?? false;
        }
    });
}

function insertDebugAuditEvent(array $overrides = []): string
{
    $eventId = $overrides['event_id'] ?? sprintf('debug-event-%02d', (int) ($overrides['append_order'] ?? 1));

    DB::table('photon_events')->insert([
        'event_id' => $eventId,
        'append_order' => $overrides['append_order'] ?? 1,
        'aggregate_type' => $overrides['aggregate_type'] ?? 'profile',
        'aggregate_id' => $overrides['aggregate_id'] ?? 'aggregate-1',
        'aggregate_version' => $overrides['aggregate_version'] ?? 1,
        'event_type' => $overrides['event_type'] ?? 'ExampleEvent',
        'schema_version' => 1,
        'payload' => json_encode(['ok' => true], JSON_THROW_ON_ERROR),
        'metadata' => json_encode(array_merge([
            'actor' => 'System',
            'is_correction' => false,
            'is_legacy' => false,
            'corrects_event_id' => null,
            'causation_id' => null,
            'command_id' => null,
        ], $overrides['metadata'] ?? []), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        'parent_event_id' => null,
        'release_id' => $overrides['release_id'] ?? null,
        'operation_id' => $overrides['operation_id'] ?? null,
        'correlation_id' => $overrides['correlation_id'] ?? null,
        'effective_at' => $overrides['effective_at'] ?? '2026-05-16 00:00:00.000000',
        'recorded_at' => $overrides['recorded_at'] ?? '2026-05-16 00:00:00.000000',
        'bumps_aggregate_version' => $overrides['bumps_aggregate_version'] ?? true,
    ]);

    return $eventId;
}

function insertDebugSagaRow(array $overrides = []): void
{
    DB::table('photon_saga_starts')->insert([
        'event_id' => $overrides['event_id'] ?? 'debug-event-01',
        'event_type' => $overrides['event_type'] ?? 'ExampleEvent',
        'aggregate_type' => $overrides['aggregate_type'] ?? 'profile',
        'aggregate_id' => $overrides['aggregate_id'] ?? 'aggregate-1',
        'aggregate_version' => $overrides['aggregate_version'] ?? 1,
        'workflow_class' => $overrides['workflow_class'] ?? 'App\\Temporal\\ExampleWorkflow',
        'status' => $overrides['status'] ?? SagaLifecycleStore::STATUS_STARTED,
        'failure_message' => $overrides['failure_message'] ?? null,
        'retry_count' => $overrides['retry_count'] ?? 0,
        'last_attempted_at' => $overrides['last_attempted_at'] ?? '2026-05-16 00:05:00.000000',
        'started_at' => $overrides['started_at'] ?? '2026-05-16 00:01:00.000000',
        'terminal_at' => $overrides['terminal_at'] ?? null,
        'started_workflow_id' => $overrides['started_workflow_id'] ?? 'wf-debug',
        'started_run_id' => $overrides['started_run_id'] ?? 'run-debug',
        'task_queue' => $overrides['task_queue'] ?? 'photon-sagas',
        'created_at' => $overrides['created_at'] ?? '2026-05-16 00:00:00.000000',
        'updated_at' => $overrides['updated_at'] ?? '2026-05-16 00:05:00.000000',
    ]);
}

it('registers the canonical debug pages through the shared plugin', function (): void {
    bindDebugAuthorizer([
        'audits' => true,
        'operations' => true,
        'sagas' => true,
    ]);

    $panel = Panel::make()->id('admin')->default();
    RootPlugin::make()->register($panel);

    expect($panel->getPages())->toContain(
        EventStreamViewer::class,
        ReplaySimulator::class,
        ProjectorInspector::class,
        PerformanceDashboards::class,
        CorrelationTreeViewer::class,
        SagaInspector::class,
    );
});

it('tails append-order rows, exposes the next cursor, and builds correlation and saga drill-ins', function (): void {
    bindDebugAuthorizer(['audits' => true, 'sagas' => true]);

    $eventId = insertDebugAuditEvent([
        'append_order' => 50,
        'event_id' => 'debug-correlation-root',
        'correlation_id' => 'corr-debug',
        'operation_id' => 'operation-debug',
        'metadata' => ['command_id' => 'command-debug'],
    ]);
    insertDebugAuditEvent([
        'append_order' => 49,
        'event_id' => 'debug-correlation-child',
        'correlation_id' => 'corr-debug',
        'metadata' => ['causation_id' => $eventId, 'corrects_event_id' => $eventId, 'is_correction' => true],
        'bumps_aggregate_version' => false,
    ]);
    insertDebugSagaRow([
        'event_id' => $eventId,
        'aggregate_id' => 'aggregate-1',
        'workflow_class' => 'App\\Temporal\\DebugWorkflow',
    ]);

    $page = app(EventStreamViewer::class);
    $page->filters = ['correlation_id' => 'corr-debug'];
    $page->highlightEventId = $eventId;

    $stream = $page->resolvedStream();
    $highlight = $page->highlightedInspection();

    expect($stream['entries'])->toHaveCount(2)
        ->and($stream['entries'][0]['correlation_url'])->toContain('debug/correlations')
        ->and($stream['entries'][0]['operation_url'])->toContain('operations')
        ->and($stream['entries'][0]['sagas'][0]['url'])->toContain('debug/sagas')
        ->and($highlight['selected']['event_id'])->toBe($eventId)
        ->and($highlight['correction_lineage'])->toHaveCount(2);
});

it('shows correlation trees with attached saga rows and missing-parent gaps', function (): void {
    bindDebugAuthorizer(['audits' => true, 'sagas' => true]);

    insertDebugAuditEvent([
        'append_order' => 60,
        'event_id' => 'debug-root',
        'correlation_id' => 'corr-tree',
        'aggregate_id' => 'tree-aggregate',
    ]);
    insertDebugAuditEvent([
        'append_order' => 61,
        'event_id' => 'debug-orphan',
        'correlation_id' => 'corr-tree',
        'aggregate_id' => 'tree-aggregate',
        'aggregate_version' => 2,
        'metadata' => ['causation_id' => 'missing-parent'],
    ]);
    insertDebugSagaRow([
        'event_id' => 'debug-root',
        'workflow_class' => 'App\\Temporal\\TreeWorkflow',
    ]);

    $page = app(CorrelationTreeViewer::class);
    $page->correlationId = 'corr-tree';
    $page->eventId = 'debug-root';

    $correlation = $page->resolvedCorrelation();

    expect($correlation['count'])->toBe(2)
        ->and($correlation['roots'][1]['missing_causation_id'])->toBe('missing-parent')
        ->and($correlation['sagas'])->toHaveCount(1);
});

it('starts replay through the shared runner and resolves projector state by rebuild type', function (): void {
    bindDebugAuthorizer(['operations' => true]);

    $replay = app(ReplaySimulator::class);
    $replay->type = ProfileProjectionRebuildDefinition::TYPE;
    $replay->target = ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET;
    $preview = $replay->resolvedPreview();
    $replay->startReplay();

    expect($preview)->toBeArray()
        ->and($preview['sourceTarget'])->toBe(ProfileProjectionRebuildDefinition::SOURCE_TARGET)
        ->and($replay->startResult['operationId'])->not->toBeEmpty();

    $inspector = app(ProjectorInspector::class);
    $inspector->type = ProfileProjectionRebuildDefinition::TYPE;
    $projector = $inspector->resolvedProjector();

    expect($projector['type'])->toBe(ProfileProjectionRebuildDefinition::TYPE)
        ->and($projector['latest_rebuild']['rebuild_operation_id'])->toBe($replay->startResult['operationId']);
});

it('keeps local saga state visible when Temporal Web is not configured', function (): void {
    bindDebugAuthorizer(['sagas' => true]);
    config()->set('photon.temporal.web_url', null);

    insertDebugAuditEvent([
        'append_order' => 70,
        'event_id' => 'debug-saga-start',
        'correlation_id' => 'corr-saga',
    ]);
    insertDebugSagaRow([
        'event_id' => 'debug-saga-start',
        'workflow_class' => 'App\\Temporal\\SagaInspectorWorkflow',
    ]);

    $page = app(SagaInspector::class);
    $page->sagaKey = 'debug-saga-start::App\\Temporal\\SagaInspectorWorkflow';

    $saga = $page->resolvedSaga();

    expect($saga['event_id'])->toBe('debug-saga-start')
        ->and($saga['temporal_web_url'])->toBeNull()
        ->and($saga['start_event_missing'])->toBeFalse();
});

it('renders the perf budget dashboard from the shared artifact store', function (): void {
    bindDebugAuthorizer(['audits' => true]);
    config()->set('photon.versioned_state.perf_budget.artifact_path', storage_path('framework/testing/perf-budget-debug.json'));
    config()->set('photon.versioned_state.perf_budget.artifact_stale_after_seconds', 3600);

    app(BudgetArtifactStore::class)->write([
        'generatedAt' => now('UTC')->toAtomString(),
        'budget' => [
            'overallPassed' => false,
            'entries' => [
                [
                    'metric' => 'photon.event_store.read_latency',
                    'percentile' => 'p99',
                    'thresholdSeconds' => 0.035,
                    'observedSeconds' => 0.041,
                    'status' => 'failed',
                    'reason' => 'threshold_exceeded',
                    'sampleCount' => 80,
                ],
            ],
        ],
        'scenarioErrors' => [],
        'ranScenarios' => ['read_latency'],
        'waiver' => null,
    ]);

    $page = app(PerformanceDashboards::class);
    $dashboard = $page->resolvedDashboard();

    expect($dashboard['artifact']['state'])->toBe('fresh')
        ->and($dashboard['gate_status'])->toBe('failed')
        ->and($dashboard['entries'][0]['thresholdSeconds'])->toBe(0.035);
});
