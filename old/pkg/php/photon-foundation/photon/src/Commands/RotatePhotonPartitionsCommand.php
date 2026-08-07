<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Async\PartitionManager;
use Init\Photon\VersionedState\Async\PartitionRotationResult;
use Init\Photon\VersionedState\Temporal\PartitionRotationWorkflow;
use Init\Photon\VersionedState\Temporal\WorkerWorkflowCatalog;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class RotatePhotonPartitionsCommand extends Command
{
    protected $signature = 'photon:partitions:rotate
        {--json : Emit structured rotation output.}';

    protected $description = 'Rotate Photon monthly event partitions, archive sealed months, and enforce retention.';

    public function handle(
        PartitionManager $partitions,
        WorkflowClient $workflows,
        WorkerWorkflowCatalog $catalog,
    ): int {
        $driver = (string) config('photon.versioned_state.partitions.rotation_driver', 'sync');

        try {
            $result = $driver === 'temporal'
                ? $partitions->rotate(archiveDeferred: true)
                : $partitions->rotate();
        } catch (\Throwable $exception) {
            $this->emit([
                'healthy' => false,
                'failures' => [['partition' => null, 'message' => $exception->getMessage()]],
                'driver' => $driver,
            ]);

            return self::FAILURE;
        }

        if ($driver === 'temporal') {
            if (! in_array(PartitionRotationWorkflow::class, $catalog->workflowClasses(), true)) {
                $result = new PartitionRotationResult(
                    $result->createdHotPartitions,
                    $result->archivedPartitions,
                    $result->purgedPartitions,
                    [...$result->failures, ['partition' => null, 'message' => 'PartitionRotationWorkflow is not registered in WorkerWorkflowCatalog.']],
                    $result->alarms,
                    archiveDeferred: true,
                );
            } else {
                $ctx = new WorkflowContext(
                    correlationId: (string) Str::uuid7(),
                    commandId: (string) Str::uuid7(),
                    actor: 'System',
                );
                $started = $workflows->start(
                    PartitionRotationWorkflow::class,
                    $ctx,
                    $ctx,
                );

                $result = new PartitionRotationResult(
                    $result->createdHotPartitions,
                    $result->archivedPartitions,
                    $result->purgedPartitions,
                    $result->failures,
                    $result->alarms,
                    archiveDeferred: true,
                    startedWorkflow: [
                        'workflow' => $started->workflowClass,
                        'workflow_id' => $started->workflowId,
                        'run_id' => $started->runId,
                        'task_queue' => $started->taskQueue,
                    ],
                );
            }
        }

        $payload = $result->toArray() + ['driver' => $driver];
        $this->emit($payload);

        return $result->isHealthy() ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function emit(array $payload): void
    {
        if ((bool) $this->option('json')) {
            $this->line((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return;
        }

        $this->line((string) json_encode($payload, JSON_UNESCAPED_SLASHES));
    }
}
