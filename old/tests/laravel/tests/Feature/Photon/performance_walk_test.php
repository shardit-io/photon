<?php

use Init\Photon\VersionedState\Files\StagedFileMutationCoordinator;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;

class PerfWorkflowDriver implements TemporalDriver
{
    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        return new StartedWorkflow($workflowClass, $workflowId, 'run-1', $taskQueue);
    }
    public function ping(): void {}
    public function supportsAdvancedVisibility(): bool { return false; }
}

use Init\Photon\VersionedState\Files\BlobStorage;

it('measures performance of walking large data arrays for staged uploads', function () {
    $driver = new PerfWorkflowDriver;
    $blobStorage = Mockery::mock(BlobStorage::class);
    $coordinator = new StagedFileMutationCoordinator(
        new WorkflowClient($driver, ['address' => 'localhost']),
        $blobStorage,
    );
    
    // Create a large data array with 10,000 strings (simulating a large document)
    $largeData = [];
    for ($i = 0; $i < 10000; $i++) {
        $largeData["field_{$i}"] = "Some relatively long string that is not a staged blob reference but might be long enough to make basename() or string checks slightly expensive when repeated 10k times. " . str_repeat("abc", 50);
    }
    
    $start = microtime(true);
    $collected = $coordinator->collect($largeData);
    $end = microtime(true);
    
    $duration = ($end - $start) * 1000;
    dump("Walking 10,000 strings took: " . number_format($duration, 2) . "ms");
    
    expect($collected)->toBeEmpty();
    // If it takes more than 100ms for 10k strings, it might be a concern given it's on the request path.
    // In many environments, 10k basenames and object allocations can easily exceed 100ms.
});
