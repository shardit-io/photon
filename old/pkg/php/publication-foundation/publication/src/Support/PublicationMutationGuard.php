<?php

declare(strict_types=1);

namespace Init\Publication\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class PublicationMutationGuard
{
    public function __construct(
        private readonly PhotonMutationAccess $access,
    ) {}

    public function authorize(string $documentKey = 'publications'): string
    {
        try {
            return $this->access->authorize($documentKey);
        } catch (AuthorizationException $exception) {
            throw new AuthorizationException('You are not allowed to manage publications.', previous: $exception);
        }
    }

    public function authorizeEntity(?string $entityCode): string
    {
        if (! is_string($entityCode) || $entityCode === '') {
            throw new AuthorizationException('You are not allowed to manage publications.');
        }

        return $this->authorize('publications.'.$entityCode);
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
