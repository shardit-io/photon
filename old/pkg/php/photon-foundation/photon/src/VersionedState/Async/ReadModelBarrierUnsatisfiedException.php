<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

use RuntimeException;

final class ReadModelBarrierUnsatisfiedException extends RuntimeException
{
    public static function forSurface(string $surface, string $lastRecordedEventId): self
    {
        return new self(sprintf(
            'Surface [%s] could not satisfy last_recorded_event_id [%s] before the guarded read executed.',
            $surface,
            $lastRecordedEventId,
        ));
    }
}
