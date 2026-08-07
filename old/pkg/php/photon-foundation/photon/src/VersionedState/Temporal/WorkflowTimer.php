<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal;

interface WorkflowTimer
{
    /**
     * @return \Generator<mixed, mixed, mixed, void>
     */
    public function sleepUntil(\DateTimeImmutable $scheduledFor): \Generator;
}
