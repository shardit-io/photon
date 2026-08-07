<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Handlers;

use Init\Photon\VersionedState\Releases\Commands\PublishRelease;
use Init\Photon\VersionedState\Releases\ReleasePublishManifest;
use Init\Photon\VersionedState\Releases\ReleasePublisher;

final class PublishReleaseHandler
{
    public function __construct(
        private readonly ReleasePublisher $publisher,
    ) {}

    public function handle(PublishRelease $command): ReleasePublishManifest
    {
        return $this->publisher->publish(
            releaseId: $command->aggregateId,
            expectedAggregateVersion: $command->expectedAggregateVersion,
        );
    }
}
