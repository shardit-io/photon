<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\Releases\Events\DraftConflictResolved;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;
use Init\Photon\VersionedState\Releases\Events\DraftRebased;

final class DraftAwareProjectionProjector extends Projector
{
    public function __construct(
        private readonly DraftAwareProjectionRegistry $registry,
        private readonly ProjectorContext $projectorContext,
        private readonly ConnectionInterface $db,
    ) {}

    protected function applyDraftMarkedStale(DraftMarkedStale $event): void
    {
        $registration = $this->currentRegistration();

        if ($registration === null) {
            return;
        }

        $this->connection()->table($registration->table)
            ->where($registration->primaryKey, $this->currentAggregateId())
            ->update([
                $registration->draftFields['stale_since'] ?? 'draft_stale_since' => $event->staleSince,
            ]);
    }

    protected function applyDraftRebased(DraftRebased $event): void
    {
        $this->updateResolvedDraft($event->draftPayload, $event->rebasedToEventId);
    }

    protected function applyDraftConflictResolved(DraftConflictResolved $event): void
    {
        $this->updateResolvedDraft($event->draftPayload, $event->rebasedToEventId);
    }

    /**
     * @param  array<string, mixed>  $draftPayload
     */
    private function updateResolvedDraft(array $draftPayload, string $rebasedToEventId): void
    {
        $registration = $this->currentRegistration();

        if ($registration === null) {
            return;
        }

        $dispatch = $this->projectorContext->currentDispatch();

        if ($dispatch === null) {
            throw new \LogicException('Draft-aware projection updates require a dispatch context.');
        }

        $this->connection()->table($registration->table)
            ->where($registration->primaryKey, $dispatch->aggregateId)
            ->update([
                $registration->draftFields['payload'] ?? 'draft_payload' => json_encode($draftPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $registration->draftFields['aggregate_version'] ?? 'draft_aggregate_version' => $dispatch->aggregateVersion,
                $registration->draftFields['base_event_id'] ?? 'draft_base_event_id' => $rebasedToEventId,
                $registration->draftFields['stale_since'] ?? 'draft_stale_since' => null,
            ]);
    }

    private function currentRegistration(): ?DraftAwareProjectionRegistration
    {
        $dispatch = $this->projectorContext->currentDispatch();

        if ($dispatch === null) {
            throw new \LogicException('Draft-aware projection updates require a dispatch context.');
        }

        return $this->registry->for($dispatch->aggregateType);
    }

    private function currentAggregateId(): string
    {
        $dispatch = $this->projectorContext->currentDispatch();

        if ($dispatch === null) {
            throw new \LogicException('Draft-aware projection updates require a dispatch context.');
        }

        return $dispatch->aggregateId;
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
