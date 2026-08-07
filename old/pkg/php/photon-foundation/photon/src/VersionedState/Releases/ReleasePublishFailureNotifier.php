<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

class ReleasePublishFailureNotifier
{
    public function notify(string $releaseId, string $scheduledEventId, string $message): void
    {
        $this->deliver($releaseId, $scheduledEventId, $message);
    }

    protected function deliver(string $releaseId, string $scheduledEventId, string $message): void
    {
        // Default shared-package adapter: no outward side effect.
    }
}
