<?php

declare(strict_types=1);

use Init\Photon\VersionedState\Files\TwoPhaseUploadWorkflow;
use Init\Photon\VersionedState\Releases\ScheduledReleaseWorkflow;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaRegistry;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\TemporalWorkerDriver;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;

final class TemporalWorkerCommandProbeSaga extends Saga
{
    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): Generator
    {
        if (app(ReplayContext::class)->isReplaying()) {
            return;
        }

        if (false) {
            yield null;
        }
    }
}

final class TemporalWorkerCapableDriver implements TemporalDriver, TemporalWorkerDriver
{
    /** @var list<array{queue:string,workflows:list<class-string>}> */
    public array $workers = [];

    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        return new StartedWorkflow($workflowClass, $workflowId, 'run', $taskQueue);
    }

    public function ping(): void {}

    public function supportsAdvancedVisibility(): bool
    {
        return true;
    }

    public function runWorker(string $taskQueue, array $workflowClasses): void
    {
        $this->workers[] = [
            'queue' => $taskQueue,
            'workflows' => $workflowClasses,
        ];
    }
}

final class TemporalWorkerClientOnlyDriver implements TemporalDriver
{
    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        return new StartedWorkflow($workflowClass, $workflowId, 'run', $taskQueue);
    }

    public function ping(): void {}

    public function supportsAdvancedVisibility(): bool
    {
        return true;
    }
}

beforeEach(function (): void {
    app()->forgetInstance(TemporalDriver::class);
    app()->forgetInstance(WorkflowClient::class);
});

it('boots the worker through the default factory and registers catalog workflows', function (): void {
    $driver = new TemporalWorkerCapableDriver;

    app()->instance(TemporalDriver::class, $driver);
    app()->instance(WorkflowClient::class, new WorkflowClient($driver, [
        'address' => 'temporal:7233',
        'namespace' => 'default',
        'task_queue' => 'photon-default',
        'search_attributes_enabled' => true,
        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
    ]));
    app(SagaRegistry::class)->register(TemporalWorkerCommandProbeSaga::class);

    $this->artisan('photon:temporal:worker', ['--queue' => 'photon-ops'])
        ->assertExitCode(0);

    expect($driver->workers)->toHaveCount(1)
        ->and($driver->workers[0]['queue'])->toBe('photon-ops')
        ->and($driver->workers[0]['workflows'])->toContain(
            ScheduledReleaseWorkflow::class,
            TwoPhaseUploadWorkflow::class,
            TemporalWorkerCommandProbeSaga::class,
        );
});

it('fails the worker command when the bound Temporal driver cannot register workflows', function (): void {
    $driver = new TemporalWorkerClientOnlyDriver;

    app()->instance(TemporalDriver::class, $driver);
    app()->instance(WorkflowClient::class, new WorkflowClient($driver, [
        'address' => 'temporal:7233',
        'namespace' => 'default',
        'task_queue' => 'photon-default',
        'search_attributes_enabled' => true,
        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
    ]));

    $this->artisan('photon:temporal:worker', ['--queue' => 'photon-ops'])
        ->expectsOutputToContain('Temporal worker exited with error')
        ->assertFailed();
});
