<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Init\Photon\VersionedState\Telemetry\BudgetArtifactStore;

uses(RefreshDatabase::class);

it('marks the artifact as missing when no perf-budget snapshot has been written yet', function (): void {
    config()->set('photon.versioned_state.perf_budget.artifact_path', storage_path('framework/testing/perf-budget-missing.json'));

    $state = app(BudgetArtifactStore::class)->inspect();

    expect($state['state'])->toBe('missing')
        ->and($state['payload'])->toBeNull();
});

it('writes and reads a fresh perf-budget artifact with the original budget payload intact', function (): void {
    $path = storage_path('framework/testing/perf-budget-written.json');
    config()->set('photon.versioned_state.perf_budget.artifact_path', $path);
    config()->set('photon.versioned_state.perf_budget.artifact_stale_after_seconds', 3600);

    app(BudgetArtifactStore::class)->write([
        'generatedAt' => now('UTC')->toAtomString(),
        'budget' => [
            'overallPassed' => true,
            'entries' => [
                [
                    'metric' => 'photon.event_store.write_latency',
                    'percentile' => 'p99',
                    'thresholdSeconds' => 0.050,
                    'observedSeconds' => 0.010,
                    'status' => 'passed',
                    'reason' => null,
                    'sampleCount' => 80,
                ],
            ],
        ],
        'scenarioErrors' => [],
        'ranScenarios' => ['write_latency'],
        'waiver' => null,
    ]);

    $state = app(BudgetArtifactStore::class)->inspect();

    expect($state['state'])->toBe('fresh')
        ->and($state['payload']['budget']['entries'][0]['status'])->toBe('passed');
});
