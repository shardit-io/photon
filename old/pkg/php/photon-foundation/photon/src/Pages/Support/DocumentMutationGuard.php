<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

/**
 * Actor stamping + authorization for page lifecycle commands.
 *
 * Mirrors Init\Publication\Support\PublicationMutationGuard but resolves the
 * actor through the same PhotonMutationAccess contract the existing page
 * writers (CreatePhotonPageController / SavePhotonPageController) already use,
 * so the studio API enforces the identical "can manage this page" gate.
 */
final class DocumentMutationGuard
{
    public function __construct(
        private readonly PhotonMutationAccess $access,
    ) {}

    public function authorize(string $documentKey): string
    {
        try {
            return $this->access->authorize($documentKey);
        } catch (AuthorizationException $exception) {
            throw new AuthorizationException('You are not allowed to manage this page.', previous: $exception);
        }
    }

    public function stampActor(Event $event, string $actor): Event
    {
        $metadata = $event->metadata;

        if ($metadata->actor === $actor) {
            return $event;
        }

        return $event->withMetadata(new EventMetadata(
            parentEventId: $metadata->parentEventId,
            correlationId: $metadata->correlationId,
            isCorrection: $metadata->isCorrection,
            isInternal: $metadata->isInternal,
            correctsEventId: $metadata->correctsEventId,
            restoredFrom: $metadata->restoredFrom,
            commandId: $metadata->commandId,
            causationId: $metadata->causationId,
            actor: $actor,
        ));
    }
}
