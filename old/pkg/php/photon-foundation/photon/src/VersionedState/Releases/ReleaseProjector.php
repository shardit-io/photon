<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\Releases\Events\ReleaseCancelled;
use Init\Photon\VersionedState\Releases\Events\ReleaseCreated;
use Init\Photon\VersionedState\Releases\Events\ReleaseDetailsUpdated;
use Init\Photon\VersionedState\Releases\Events\ReleasePublished;
use Init\Photon\VersionedState\Releases\Events\ReleasePublishFailed;
use Init\Photon\VersionedState\Releases\Events\ReleasePublishFailureNotified;
use Init\Photon\VersionedState\Releases\Events\ReleaseRenamed;
use Init\Photon\VersionedState\Releases\Events\ReleaseScheduled;

final class ReleaseProjector extends Projector
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly ProjectorContext $projectorContext,
    ) {}

    protected function applyReleaseCreated(ReleaseCreated $event): void
    {
        $releaseId = $this->currentAggregateId();
        $timestamp = $this->currentRecordedAt();

        $row = [
            'id' => $releaseId,
            'name' => $event->name,
            'status' => Release::STATUS_DRAFT,
            'aggregate_version' => $this->currentAggregateVersion(),
            'scheduled_for' => null,
            'published_at' => null,
            'published_manifest' => null,
            'cancelled_at' => null,
            'cancellation_reason' => null,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];

        $this->connection()->table('releases')->upsert(
            [$row],
            ['id'],
            array_values(array_filter(
                array_keys($row),
                static fn (string $column): bool => $column !== 'id',
            )),
        );

        $this->syncDependencies($releaseId, $event->dependsOnReleaseIds, $timestamp);
    }

    protected function applyReleaseRenamed(ReleaseRenamed $event): void
    {
        $this->connection()->table('releases')
            ->where('id', $this->currentAggregateId())
            ->update([
                'name' => $event->name,
                'aggregate_version' => $this->currentAggregateVersion(),
                'updated_at' => $this->currentRecordedAt(),
            ]);
    }

    protected function applyReleaseDetailsUpdated(ReleaseDetailsUpdated $event): void
    {
        $releaseId = $this->currentAggregateId();
        $timestamp = $this->currentRecordedAt();

        $this->connection()->table('releases')
            ->where('id', $releaseId)
            ->update([
                'name' => $event->name,
                'aggregate_version' => $this->currentAggregateVersion(),
                'updated_at' => $timestamp,
            ]);

        $this->syncDependencies($releaseId, $event->dependsOnReleaseIds, $timestamp);
    }

    protected function applyReleaseScheduled(ReleaseScheduled $event): void
    {
        $this->connection()->table('releases')
            ->where('id', $this->currentAggregateId())
            ->update([
                'status' => Release::STATUS_SCHEDULED,
                'aggregate_version' => $this->currentAggregateVersion(),
                'scheduled_for' => $this->formatTimestamp($event->scheduledFor),
                'updated_at' => $this->currentRecordedAt(),
            ]);
    }

    protected function applyReleaseCancelled(ReleaseCancelled $event): void
    {
        $this->connection()->table('releases')
            ->where('id', $this->currentAggregateId())
            ->update([
                'status' => Release::STATUS_CANCELLED,
                'aggregate_version' => $this->currentAggregateVersion(),
                'scheduled_for' => null,
                'cancelled_at' => $this->formatTimestamp($event->cancelledAt) ?? $this->currentRecordedAt(),
                'cancellation_reason' => $event->reason,
                'updated_at' => $this->currentRecordedAt(),
            ]);
    }

    protected function applyReleasePublished(ReleasePublished $event): void
    {
        $this->connection()->table('releases')
            ->where('id', $this->currentAggregateId())
            ->update([
                'status' => Release::STATUS_PUBLISHED,
                'aggregate_version' => $this->currentAggregateVersion(),
                'scheduled_for' => null,
                'published_at' => $this->formatTimestamp($event->publishedAt) ?? $this->currentRecordedAt(),
                'published_manifest' => $this->encodeJson($event->manifest->toArray()),
                'updated_at' => $this->currentRecordedAt(),
            ]);
    }

    protected function applyReleasePublishFailed(ReleasePublishFailed $event): void
    {
        $this->connection()->table('releases')
            ->where('id', $this->currentAggregateId())
            ->update([
                'status' => Release::STATUS_DRAFT,
                'aggregate_version' => $this->currentAggregateVersion(),
                'scheduled_for' => null,
                'updated_at' => $this->currentRecordedAt(),
            ]);
    }

    protected function applyReleasePublishFailureNotified(ReleasePublishFailureNotified $event): void {}

    /**
     * @param  list<string>  $dependsOnReleaseIds
     */
    private function syncDependencies(string $releaseId, array $dependsOnReleaseIds, string $timestamp): void
    {
        $this->connection()->table('release_dependencies')
            ->where('release_id', $releaseId)
            ->delete();

        if ($dependsOnReleaseIds === []) {
            return;
        }

        $rows = array_map(
            static fn (string $dependsOnReleaseId): array => [
                'release_id' => $releaseId,
                'depends_on_release_id' => $dependsOnReleaseId,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            $dependsOnReleaseIds,
        );

        $this->connection()->table('release_dependencies')->insert($rows);
    }

    private function currentAggregateId(): string
    {
        return $this->projectorContext->currentDispatch()?->aggregateId
            ?? throw new \LogicException('ReleaseProjector requires a dispatch context.');
    }

    private function currentRecordedAt(): string
    {
        return $this->projectorContext->currentDispatch()?->recordedAt
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.u')
            ?? throw new \LogicException('ReleaseProjector requires a dispatch context.');
    }

    private function currentAggregateVersion(): int
    {
        return $this->projectorContext->currentDispatch()?->aggregateVersion
            ?? throw new \LogicException('ReleaseProjector requires a dispatch context.');
    }

    private function formatTimestamp(?DateTimeImmutable $timestamp): ?string
    {
        if ($timestamp === null) {
            return null;
        }

        return $timestamp->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }

    private function encodeJson(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
