<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Commands;

use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\DefersExpectedVersionCheck;

/**
 * Resolves a stale page draft via per-field selections (draft vs current).
 *
 * Mirrors Init\Publication\Commands\ResolvePublicationDraftConflict. The
 * three-way merge surface for pages is a later-phase concern (the Document
 * DraftAwareProjectionRegistration ships no mergeSurfaceProvider yet), so the
 * handler rejects when no manual stale-draft resolution is available.
 */
final class ResolveDocumentDraftConflict extends Command implements AggregateScopedCommand, DefersExpectedVersionCheck
{
    /**
     * @param  array<string, string>  $fieldSelections
     */
    public function __construct(
        public readonly string $documentId,
        public readonly array $fieldSelections,
        int $expectedAggregateVersion,
        public readonly ?string $scopeId = null,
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
