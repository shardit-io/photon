<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Commands;

use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotInput;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\DefersExpectedVersionCheck;

/**
 * Records a server-side draft for an event-sourced page (default workspace).
 *
 * Mirrors Init\Publication\Commands\SavePublicationDraft. `scopeId`/`releaseId`
 * are carried from the start so branch-scoped drafts (a later phase) can reuse
 * the same command; default workspace always passes null.
 *
 * A1/P5/P3b — an OPTIONAL `bodySnapshot` carries a per-draft body. When present
 * (and `es_draft_body` is on) the handler provisions a DISTINCT DocumentBody
 * aggregate for the draft and stamps its id onto DocumentDraftSaved, so publish
 * re-points body_ref at it. Null (the default-workspace default) keeps the draft
 * metadata-only and the served body pinned to the published aggregate.
 */
final class SaveDocumentDraft extends Command implements AggregateScopedCommand, DefersExpectedVersionCheck
{
    /**
     * @param  array<string, mixed>  $documentPayload
     */
    public function __construct(
        public readonly string $documentId,
        public readonly array $documentPayload,
        int $expectedAggregateVersion,
        public readonly ?string $scopeId = null,
        public readonly ?string $releaseId = null,
        public readonly ?DocumentBodySnapshotInput $bodySnapshot = null,
    ) {
        parent::__construct($expectedAggregateVersion);
    }

    public function aggregateType(): string
    {
        return Document::TYPE;
    }

    public function aggregateId(): string
    {
        return $this->documentId;
    }
}
