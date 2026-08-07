<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Init\Photon\Pages\Aggregates\Document as DocumentAggregate;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\EventStore;

/**
 * Read-side helper for the page lifecycle studio endpoints.
 *
 * Mirrors the editor-state slice of Init\Publication\Support\PublicationEventQuery
 * but reads the existing photon_document_views projection + photon_events stream
 * directly. History/restore remain owned by the GENERIC versioned-state endpoints
 * — this class only feeds the page-studio state + conflict surfaces.
 */
final class DocumentEventQuery
{
    /**
     * Head aggregate_version of the live (release_id IS NULL) stream — the value
     * a draft/publish/discard command must echo as expected_aggregate_version.
     */
    public function latestAggregateVersion(string $documentId): int
    {
        $version = $this->liveEventsQuery($documentId)
            ->orderByDesc('aggregate_version')
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->value('aggregate_version');

        return is_numeric($version) ? max(0, (int) $version) : 0;
    }

    public function latestEventId(string $documentId): ?string
    {
        // Order by recorded_at (NOT aggregate_version) — release-framework
        // markers like DraftMarkedStale do not increment the aggregate version,
        // so a later-recorded marker shares an earlier event's version; ordering
        // by version first would return a stale baseline once those appear.
        $eventId = $this->liveEventsQuery($documentId)
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->value('event_id');

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    /**
     * @return array{expected_aggregate_version:int,has_server_draft:bool,baseline_event_id:?string}
     */
    public function editorState(DocumentView $record): array
    {
        return [
            'expected_aggregate_version' => $this->latestAggregateVersion((string) $record->getKey()),
            'has_server_draft' => is_array($record->draft_payload),
            'baseline_event_id' => $this->latestEventId((string) $record->getKey()),
        ];
    }

    private function liveEventsQuery(string $documentId): Builder
    {
        return DB::table(EventStore::TABLE)
            ->where('aggregate_type', DocumentAggregate::TYPE)
            ->where('aggregate_id', $documentId)
            ->whereNull('release_id');
    }
}
