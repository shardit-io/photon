<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files\Sagas;

use Generator;
use Init\Photon\VersionedState\Files\CleanupStagedUploadsActivity;
use Init\Photon\VersionedState\Files\Events\EntityCreationFailed;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaLifecycleStore;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;

/**
 * Saga that reacts to failed entity creation by purging its staged uploads.
 */
final class CleanupStagedUploadsOnEntityCreationFailure extends Saga
{
    public function __construct(
        private readonly ReplayContext $replay,
        private readonly SagaLifecycleStore $lifecycle,
    ) {}

    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): Generator
    {
        if ($this->replay->isReplaying()) {
            return;
        }

        $event = $start->event();

        if (! $event instanceof EntityCreationFailed) {
            throw new \LogicException(sprintf(
                'Expected %s, got [%s].',
                EntityCreationFailed::class,
                $event::class,
            ));
        }

        $plan = $this->stepPlan();
        $plan->step(
            'cleanup-staged-uploads',
            forward: function () use ($event): Generator {
                // Soft-detect Temporal to avoid hard dependency in foundation
                $isInWorkflow = false;
                if (class_exists(\Temporal\Workflow::class)) {
                    try {
                        // Workflow::isInWorkflow() may throw if called outside of a workflow context
                        // while the SDK is present but uninitialized.
                        $isInWorkflow = \Temporal\Workflow::isInWorkflow();
                    } catch (\Throwable) {
                        $isInWorkflow = false;
                    }
                }

                if ($isInWorkflow) {
                    // Use Temporal-native non-blocking activity call if we are in a workflow context
                    $cleanup = \Temporal\Workflow::newActivityStub(
                        CleanupStagedUploadsActivity::class,
                        \Temporal\Activity\ActivityOptions::new()->withStartToCloseTimeout(\DateInterval::createFromDateString('5 minutes'))
                    );
                    yield $cleanup->cleanupForEntityCreationFailure($event);
                } else {
                    // Fallback for synchronous test environments (ImmediatePhotonWorkflowDriver)
                    // We resolve from container only in the fallback path to keep the workflow thread clean.
                    app(CleanupStagedUploadsActivity::class)->cleanupForEntityCreationFailure($event);
                }
            }
        );

        try {
            yield from $plan->execute();
            
            $this->lifecycle->markCompleted($start->eventId(), self::class);
        } catch (\Throwable $exception) {
            $message = trim($exception->getMessage()) !== ''
                ? trim($exception->getMessage())
                : $exception::class;

            $this->lifecycle->markFailed($start->eventId(), self::class, 0, $message);

            throw $exception;
        }
    }
}
