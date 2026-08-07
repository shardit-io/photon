<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ScheduledReleasePublishFailedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $releaseId,
        public readonly string $scheduledEventId,
        public readonly string $message,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Scheduled release publish failed')
            ->line('A scheduled release publish attempt failed.')
            ->line('Failure code: '.$this->message)
            ->line('Review Photon release history and application logs for full details.');
    }
}
