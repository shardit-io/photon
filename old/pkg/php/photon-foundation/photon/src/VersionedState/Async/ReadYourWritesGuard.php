<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

use Closure;
use Illuminate\Database\ConnectionInterface;

final class ReadYourWritesGuard
{
    public function __construct(
        private readonly ReadBarrierRegistry $barriers,
        private readonly ConnectionInterface $db,
        private readonly StickyReadStore $stickyReads,
        private readonly int $maxAttempts = 5,
        private readonly int $delayUs = 200_000,
    ) {}

    public function read(string $surface, mixed $subject, ?string $lastRecordedEventId, Closure $read): mixed
    {
        $token = is_string($lastRecordedEventId) ? trim($lastRecordedEventId) : '';

        if ($token === '') {
            return $read();
        }

        $barrier = $this->barriers->for($surface);
        if (! $this->stickyReads->matches($surface, $subject, $token)) {
            $this->stickyReads->remember($surface, $subject, $token);
        }

        return $this->usingStickyPrimaryReads(function () use ($barrier, $surface, $subject, $token, $read): mixed {
            if ($barrier->hasSatisfied($subject, $token)) {
                $result = $read();
                $this->stickyReads->forget($surface, $subject);

                return $result;
            }

            for ($attempt = 1; $attempt < $this->maxAttempts; $attempt++) {
                usleep($this->delayUs);

                if ($barrier->hasSatisfied($subject, $token)) {
                    $result = $read();
                    $this->stickyReads->forget($surface, $subject);

                    return $result;
                }
            }

            $barrier->catchUp($subject, $token);

            if (! $barrier->hasSatisfied($subject, $token)) {
                throw ReadModelBarrierUnsatisfiedException::forSurface($surface, $token);
            }

            $result = $read();
            $this->stickyReads->forget($surface, $subject);

            return $result;
        });
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    private function usingStickyPrimaryReads(Closure $read): mixed
    {
        $this->db->useWriteConnectionWhenReading(true);

        try {
            return $read();
        } finally {
            $this->db->useWriteConnectionWhenReading(false);
        }
    }
}
