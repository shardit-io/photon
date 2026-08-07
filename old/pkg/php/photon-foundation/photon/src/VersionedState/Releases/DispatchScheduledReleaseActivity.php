<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Illuminate\Database\ConnectionInterface;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Commands\PublishRelease;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

class DispatchScheduledReleaseActivity extends PhotonActivity
{
    public function publish(string $releaseId, int $expectedAggregateVersion): bool
    {
        AssertNoSideEffectsDuringReplay::assert('Scheduled release dispatch must not run during replay.');

        $currentVersion = $this->connection()->table(EventStore::TABLE)
            ->where('aggregate_type', Release::TYPE)
            ->where('aggregate_id', $releaseId)
            ->whereNull('release_id')
            ->orderByDesc('aggregate_version')
            ->value('aggregate_version');

        if ((int) ($currentVersion ?? 0) !== $expectedAggregateVersion) {
            return false;
        }

        ScheduledReleaseExecutionScope::scope(function () use ($releaseId, $expectedAggregateVersion): void {
            $this->dispatch(new PublishRelease(
                aggregateId: $releaseId,
                expectedAggregateVersion: $expectedAggregateVersion,
            ));
        });

        return true;
    }

    private function connection(): ConnectionInterface
    {
        /** @var ConnectionInterface $db */
        $db = app(ConnectionInterface::class);

        return $db;
    }
}
