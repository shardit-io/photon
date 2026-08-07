<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Events\ReleasePublishFailed;
use Init\Photon\VersionedState\Releases\Events\ReleasePublishFailureNotified;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

class RecordReleasePublishFailureActivity extends PhotonActivity
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly ReleasePublishFailureNotifier $notifier,
    ) {}

    public function record(string $releaseId, string $scheduledEventId, string $message): void
    {
        AssertNoSideEffectsDuringReplay::assert('Release publish failure recording must not run during replay.');

        $failureEventId = $this->existingFailureEventId($releaseId, $scheduledEventId);

        if ($failureEventId === null) {
            $release = Release::reconstitute($this->resolveEventStore()->loadStream(Release::TYPE, $releaseId));

            if (! $release->exists() || ! $release->isScheduledOccurrenceActive($scheduledEventId)) {
                return;
            }

            $failure = $release->publishFailed(
                scheduledEventId: $scheduledEventId,
                message: $message,
                failedAt: new DateTimeImmutable('now'),
            );

            $this->recordEvent(
                $failure,
                Release::TYPE,
                $releaseId,
                $release->version(),
            );

            $failureEventId = $failure->eventId;
        }

        if ($this->notificationRecorded($releaseId, $scheduledEventId)) {
            return;
        }

        $this->notifier->notify($releaseId, $scheduledEventId, $message);

        if ($this->notificationRecorded($releaseId, $scheduledEventId)) {
            return;
        }

        $release = Release::reconstitute($this->resolveEventStore()->loadStream(Release::TYPE, $releaseId));

        $this->recordEvent(
            $release->publishFailureNotified(
                scheduledEventId: $scheduledEventId,
                notifiedAt: new DateTimeImmutable('now'),
            ),
            Release::TYPE,
            $releaseId,
        );
    }

    private function existingFailureEventId(string $releaseId, string $scheduledEventId): ?string
    {
        $eventId = $this->connection()->table(EventStore::TABLE)
            ->where('aggregate_type', Release::TYPE)
            ->where('aggregate_id', $releaseId)
            ->where('event_type', ReleasePublishFailed::class)
            ->where('payload->scheduledEventId', $scheduledEventId)
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->value('event_id');

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    private function notificationRecorded(string $releaseId, string $scheduledEventId): bool
    {
        return $this->connection()->table(EventStore::TABLE)
            ->where('aggregate_type', Release::TYPE)
            ->where('aggregate_id', $releaseId)
            ->where('event_type', ReleasePublishFailureNotified::class)
            ->where('payload->scheduledEventId', $scheduledEventId)
            ->exists();
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
