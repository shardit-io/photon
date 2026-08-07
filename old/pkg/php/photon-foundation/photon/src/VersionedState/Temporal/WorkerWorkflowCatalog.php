<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal;

use Init\Photon\VersionedState\Files\TwoPhaseUploadWorkflow;
use Init\Photon\VersionedState\Files\BatchTwoPhaseUploadWorkflow;
use Init\Photon\VersionedState\Releases\ScheduledReleaseWorkflow;
use Init\Photon\VersionedState\Sagas\SagaRegistry;
use Init\Photon\VersionedState\Temporal\PartitionRotationWorkflow;

final class WorkerWorkflowCatalog
{
    /** @var array<class-string, true> */
    private array $registered = [];

    public function __construct(
        private readonly SagaRegistry $sagas,
    ) {}

    /**
     * Register an extra Temporal workflow class so the worker picks it up.
     *
     * Kits call this from their ServiceProvider::boot() to expose scheduled or
     * extension workflows (e.g. periodic reindex, scheduled release-author hooks)
     * without having to patch core. Built-in workflows from sagas and the core
     * (TwoPhaseUpload, ScheduledRelease, PartitionRotation) are merged in
     * automatically by {@see self::workflowClasses()}.
     *
     * Idempotent: registering the same class twice is a no-op.
     *
     * @param  class-string  $workflowClass
     */
    public function register(string $workflowClass): void
    {
        $this->registered[$workflowClass] = true;
    }

    /**
     * @return list<class-string>
     */
    public function workflowClasses(): array
    {
        $classes = $this->sagas->workflowClasses();
        array_unshift(
            $classes,
            TwoPhaseUploadWorkflow::class,
            BatchTwoPhaseUploadWorkflow::class,
            ScheduledReleaseWorkflow::class,
            PartitionRotationWorkflow::class
        );

        foreach (array_keys($this->registered) as $class) {
            $classes[] = $class;
        }

        return array_values(array_unique($classes));
    }
}
