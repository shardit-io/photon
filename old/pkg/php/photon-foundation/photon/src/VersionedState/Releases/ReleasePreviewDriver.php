<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\ProjectorDispatchContext;

interface ReleasePreviewDriver
{
    public function apply(Event $event, ProjectorDispatchContext $context): void;

    public function cleanup(string $releaseId, string $aggregateId): void;
}
