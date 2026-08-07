<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Init\Photon\VersionedState\Temporal\PhotonWorkflow;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowTimer;

final class ScheduledReleaseWorkflow extends PhotonWorkflow
{
    public function __construct(
        private readonly WorkflowTimer $timer,
        private readonly ValidateScheduledReleaseActivity $validationActivity,
        private readonly DispatchScheduledReleaseActivity $publishActivity,
        private readonly RecordReleasePublishFailureActivity $failureActivity,
    ) {}

    #[WorkflowMethod]
    public function run(
        WorkflowContext $context,
        string $releaseId,
        string $scheduledEventId,
        \DateTimeImmutable $scheduledFor,
    ): \Generator
    {
        yield from $this->timer->sleepUntil($scheduledFor);

        $validation = $this->validationActivity->validate($releaseId, $scheduledEventId);

        if (! $validation->shouldPublish()) {
            if ($validation->shouldRecordFailure()) {
                $this->failureActivity->record(
                    $releaseId,
                    $scheduledEventId,
                    $validation->message ?? 'Scheduled release publish failed.',
                );
            }

            return;
        }

        try {
            $published = $this->publishActivity->publish(
                $releaseId,
                $validation->expectedAggregateVersion ?? 0,
            );

            if (! $published) {
                return;
            }
        } catch (\Throwable $exception) {
            if (function_exists('report')) {
                report($exception);
            }

            $this->failureActivity->record(
                $releaseId,
                $scheduledEventId,
                self::sanitizeFailureMessage($exception),
            );
        }
    }

    private static function sanitizeFailureMessage(\Throwable $exception): string
    {
        if ($exception instanceof \LogicException) {
            $message = trim($exception->getMessage());

            if ($message !== '') {
                return $message;
            }
        }

        return 'Scheduled release publish failed.';
    }
}
