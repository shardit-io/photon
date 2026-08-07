<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Authorization;

use Illuminate\Auth\Access\AuthorizationException;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class CatalogMutationGuard
{
    public const string DOCUMENT_KEY = 'catalog';

    public function __construct(
        private readonly PhotonMutationAccess $access,
    ) {}

    public function authorize(string $documentKey = self::DOCUMENT_KEY): string
    {
        try {
            return $this->access->authorize($documentKey);
        } catch (AuthorizationException $exception) {
            throw new AuthorizationException('You are not allowed to manage catalog items.', previous: $exception);
        }
    }

    public function stampActor(Event $event, string $actor): Event
    {
        if ($event->metadata->actor === $actor) {
            return $event;
        }

        return $event->withMetadata(EventMetadata::fromArray(array_merge(
            $event->metadata->toArray(),
            ['actor' => $actor],
        )));
    }
}
