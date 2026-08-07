<?php

declare(strict_types=1);

namespace Init\Photon\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Init\Photon\VersionedState\Async\OutboxWorker;

final class DrainEventOutbox implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $uniqueFor = 30;

    /**
     * @param  list<class-string>  $projectors
     * @param  list<string>  $aggregateIds
     */
    public function __construct(
        public readonly int $limit = 100,
        public readonly array $projectors = [],
        public readonly ?string $untilEventId = null,
        public readonly array $aggregateIds = [],
    ) {
        $this->afterCommit = false;
    }

    public function handle(OutboxWorker $worker): void
    {
        if ($this->projectors === []) {
            $worker->runOnce($this->limit);
        } else {
            $worker->runForProjectors(
                $this->projectors,
                $this->untilEventId,
                $this->limit,
                $this->aggregateIds,
            );
        }

        if ($this->untilEventId !== null) {
            return;
        }

        $delay = $worker->nextDrainDelaySeconds(
            $this->projectors,
            null,
            $this->aggregateIds,
        );

        if ($delay !== null) {
            $this->release($delay);
        }
    }

    public function uniqueId(): string
    {
        return sha1(json_encode([
            'limit' => $this->limit,
            'projectors' => $this->projectors,
            'until_event_id' => $this->untilEventId,
            'aggregate_ids' => $this->aggregateIds,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'photon-event-outbox');
    }
}
