<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal;

interface TemporalWorkerDriver
{
    /**
     * @param  list<class-string>  $workflowClasses
     */
    public function runWorker(string $taskQueue, array $workflowClasses): void;
}
