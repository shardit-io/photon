<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\References;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\References\Events\ReferenceCreated;
use Init\Photon\VersionedState\References\Events\ReferenceRemoved;
use Init\Photon\VersionedState\References\Events\ReferenceUpdated;

/**
 * Projects reference events into the photon_references table.
 *
 * Idempotent on Created/Updated by writing through updateOrInsert keyed on
 * reference_id, so replays converge.
 */
final class ReferenceProjector extends Projector
{
    public const TABLE = 'photon_references';

    public function __construct(private readonly ConnectionInterface $db) {}

    protected function applyReferenceCreated(ReferenceCreated $event): void
    {
        $now = $this->nowUtc();

        $this->connection()->table(self::TABLE)->updateOrInsert(
            ['reference_id' => $event->referenceId],
            [
                'source_aggregate_type' => $event->sourceAggregateType,
                'source_aggregate_id' => $event->sourceAggregateId,
                'target_aggregate_type' => $event->targetAggregateType,
                'target_aggregate_id' => $event->targetAggregateId,
                'binding_kind' => $event->binding->kind->value,
                'pinned_aggregate_version' => $event->binding->pinnedAggregateVersion,
                'pinned_time' => $event->binding->pinnedTime?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),
                'metadata' => json_encode($event->binding->metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    protected function applyReferenceUpdated(ReferenceUpdated $event): void
    {
        $now = $this->nowUtc();

        $this->connection()->table(self::TABLE)
            ->where('reference_id', $event->referenceId)
            ->update([
                'target_aggregate_type' => $event->targetAggregateType,
                'target_aggregate_id' => $event->targetAggregateId,
                'binding_kind' => $event->binding->kind->value,
                'pinned_aggregate_version' => $event->binding->pinnedAggregateVersion,
                'pinned_time' => $event->binding->pinnedTime?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),
                'metadata' => json_encode($event->binding->metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => $now,
            ]);
    }

    protected function applyReferenceRemoved(ReferenceRemoved $event): void
    {
        $this->connection()->table(self::TABLE)
            ->where('reference_id', $event->referenceId)
            ->delete();
    }

    private function nowUtc(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
