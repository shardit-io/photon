<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Init\Photon\VersionedState\Temporal\PartitionRotationWorkflow;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkerWorkflowCatalog;

final class PartitionRotationRecordingDriver implements TemporalDriver
{
    /** @var list<array{workflowId:string,workflowClass:string,taskQueue:string,args:list<mixed>}> */
    public array $starts = [];

    /** @var array<string, StartedWorkflow> */
    private array $startedByWorkflowId = [];

    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        if (isset($this->startedByWorkflowId[$workflowId])) {
            return $this->startedByWorkflowId[$workflowId];
        }

        $this->starts[] = [
            'workflowId' => $workflowId,
            'workflowClass' => $workflowClass,
            'taskQueue' => $taskQueue,
            'args' => $args,
        ];

        return $this->startedByWorkflowId[$workflowId] = new StartedWorkflow($workflowClass, $workflowId, 'run-partitions', $taskQueue);
    }

    public function ping(): void {}

    public function supportsAdvancedVisibility(): bool
    {
        return true;
    }
}

beforeEach(function (): void {
    config()->set('photon.versioned_state.partitions.rotation_driver', 'temporal');
    $driver = new PartitionRotationRecordingDriver;
    app()->instance(TemporalDriver::class, $driver);
    app()->instance(WorkflowClient::class, new WorkflowClient($driver, [
        'address' => 'temporal:7233',
        'namespace' => 'default',
        'task_queue' => 'photon-default',
        'search_attributes_enabled' => true,
        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
    ]));
});

it('registers the partition rotation workflow in the worker catalog', function (): void {
    expect(app(WorkerWorkflowCatalog::class)->workflowClasses())
        ->toContain(PartitionRotationWorkflow::class);
});

it('starts the partition rotation workflow through the artisan entrypoint when temporal rotation is enabled', function (): void {
    $this->artisan('photon:partitions:rotate', ['--json' => true])
        ->assertExitCode(0);

    $driver = app(TemporalDriver::class);
    assert($driver instanceof PartitionRotationRecordingDriver);

    expect($driver->starts)->toHaveCount(1)
        ->and($driver->starts[0]['workflowClass'])->toBe(PartitionRotationWorkflow::class);
});
