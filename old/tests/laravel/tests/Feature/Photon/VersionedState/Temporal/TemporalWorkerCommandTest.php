<?php

declare(strict_types=1);

use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Symfony\Component\Console\Command\Command as SymfonyCommand;

final class TemporalWorkerHealthyDriver implements TemporalDriver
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

final class TemporalWorkerUnhealthyDriver implements TemporalDriver
{
    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        return new StartedWorkflow($workflowClass, $workflowId, 'run', $taskQueue);
    }

    public function ping(): void
    {
        throw new RuntimeException('temporal frontend down');
    }

    public function supportsAdvancedVisibility(): bool
    {
        return true;
    }
}

function bindWorkflowClient(TemporalDriver $driver, array $config = []): void
{
    $cfg = array_replace([
        'address' => 'temporal:7233',
        'namespace' => 'default',
        'task_queue' => 'default',
        'search_attributes_enabled' => true,
        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
    ], $config);

    app()->instance(WorkflowClient::class, new WorkflowClient($driver, $cfg));
}

it('artisan list shows photon:temporal:worker', function (): void {
    $kernel = app(\Illuminate\Contracts\Console\Kernel::class);
    $kernel->call('list');
    $output = $kernel->output();

    expect($output)->toContain('photon:temporal:worker');
});

it('--health-check-only exits 0 when Temporal is healthy', function (): void {
    bindWorkflowClient(new TemporalWorkerHealthyDriver);

    $this->artisan('photon:temporal:worker', ['--health-check-only' => true])
        ->assertExitCode(0);
});

it('--health-check-only exits non-zero when Temporal is unhealthy', function (): void {
    bindWorkflowClient(new TemporalWorkerUnhealthyDriver);

    $this->artisan('photon:temporal:worker', ['--health-check-only' => true])
        ->assertFailed();
});

it('--health-check-only exits non-zero when Temporal is unconfigured', function (): void {
    bindWorkflowClient(new TemporalWorkerHealthyDriver, ['address' => '']);

    $this->artisan('photon:temporal:worker', ['--health-check-only' => true])
        ->assertFailed();
});
