<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal;

use DateTimeImmutable;
use DateTimeZone;

final class TemporalWorkflowTimer implements WorkflowTimer
{
    public function sleepUntil(DateTimeImmutable $scheduledFor): \Generator
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $delaySeconds = $scheduledFor->getTimestamp() - $now->getTimestamp();

        if ($delaySeconds <= 0) {
            if (false) {
                yield null;
            }

            return;
        }

        if (! class_exists(\Temporal\Workflow::class)) {
            throw new \LogicException(
                'ScheduledReleaseWorkflow requires temporal/sdk at worker runtime so it can yield a durable timer.',
            );
        }

        $timer = \forward_static_call([\Temporal\Workflow::class, 'timer'], $delaySeconds);

        if ($timer instanceof \Generator) {
            yield from $timer;

            return;
        }

        yield $timer;
    }
}
