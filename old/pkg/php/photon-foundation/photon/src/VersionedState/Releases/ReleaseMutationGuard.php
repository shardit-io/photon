<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Illuminate\Auth\Access\AuthorizationException;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class ReleaseMutationGuard
{
    public function __construct(
        private readonly PhotonMutationAccess $access,
    ) {}

    public function authorize(string $documentKey = 'releases'): string
    {
        try {
            return $this->access->authorize($documentKey);
        } catch (AuthorizationException $exception) {
            throw new AuthorizationException('You are not allowed to manage releases.', previous: $exception);
        }
    }

    public function stampActor(Event $event, string $actor): Event
    {
        $metadata = $event->metadata;

        if ($metadata->actor === $actor) {
            return $event;
        }

        return $event->withMetadata(EventMetadata::fromArray(array_merge(
            $metadata->toArray(),
            ['actor' => $actor],
        )));
    }
}
