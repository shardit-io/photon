<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class DocumentDraftSaved extends Event
{
    /**
     * @param  array<string, mixed>  $documentPayload
     * @param  string|null  $draftBodyAggregateId  A1/P5 — when set, the draft's body
     *                                             lives in this SEPARATE DocumentBody aggregate (distinct from the published
     *                                             one), so the draft body stays dark until publish re-points body_ref at it.
     *                                             Null (the only value any caller produces today) keeps the draft body
     *                                             descriptor pinned to the current published body — back-compat for every
     *                                             existing event.
     */
    public function __construct(
        public readonly string $documentId,
        public readonly array $documentPayload,
        public readonly ?string $scopeId = null,
        public readonly ?string $draftBodyAggregateId = null,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
