<?php

declare(strict_types=1);

namespace App\Photon\Releases;

use App\Notifications\ScheduledReleasePublishFailedNotification;
use Illuminate\Support\Facades\Notification;
use Init\Photon\VersionedState\Releases\ReleasePublishFailureNotifier;

final class MailReleasePublishFailureNotifier extends ReleasePublishFailureNotifier
{
    protected function deliver(string $releaseId, string $scheduledEventId, string $message): void
    {
        $recipient = config('photon.versioned_state.releases.failure_notifications.recipient');

        if (! is_string($recipient) || trim($recipient) === '') {
            return;
        }

        Notification::route('mail', $recipient)->notify(
            new ScheduledReleasePublishFailedNotification(
                releaseId: $releaseId,
                scheduledEventId: $scheduledEventId,
                message: 'scheduled_release_publish_failed',
            ),
        );
    }
}
