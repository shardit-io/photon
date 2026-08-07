<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class ValidateScheduledReleaseActivity extends PhotonActivity
{
    public function __construct(
        private readonly DependencyGate $dependencies,
    ) {}

    public function validate(string $releaseId, string $scheduledEventId): ScheduledReleaseValidationResult
    {
        AssertNoSideEffectsDuringReplay::assert('Scheduled release validation must not run during replay.');

        $release = Release::reconstitute($this->resolveEventStore()->loadStream(Release::TYPE, $releaseId));

        if (
            ! $release->exists()
            || ! $release->isScheduledOccurrenceActive($scheduledEventId)
            || $release->scheduledFor() === null
            || $release->status() === Release::STATUS_CANCELLED
            || $release->status() === Release::STATUS_PUBLISHED
        ) {
            return ScheduledReleaseValidationResult::skip();
        }

        try {
            $this->dependencies->assertPublishable($release);
        } catch (\LogicException $exception) {
            return ScheduledReleaseValidationResult::blocked($exception->getMessage());
        }

        return ScheduledReleaseValidationResult::publishable($release->version());
    }
}
