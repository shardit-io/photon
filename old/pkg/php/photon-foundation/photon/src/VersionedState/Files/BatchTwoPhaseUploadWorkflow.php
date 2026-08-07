<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files;

use Generator;
use Init\Photon\VersionedState\Temporal\PhotonWorkflow;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;
use Temporal\Workflow;
use Temporal\Activity\ActivityOptions;

class BatchTwoPhaseUploadWorkflow extends PhotonWorkflow
{
    public function __construct(
        private readonly FinalizeStagedBlobActivity $finalizeActivity,
        private readonly CleanupStagedBlobActivity $cleanupActivity,
    ) {}

    #[WorkflowMethod]
    public function execute(WorkflowContext $context, BatchTwoPhaseUploadRequest $batch): Generator
    {
        return WorkflowContext::scope($context, function () use ($batch): Generator {
            if (class_exists(\Temporal\Workflow::class) && Workflow::isInWorkflow()) {
                // Try to use Temporal-native non-blocking activity calls
                $promises = [];
                $options = ActivityOptions::new()
                    ->withStartToCloseTimeout(\DateInterval::createFromDateString('5 minutes'));

                foreach ($batch->requests as $request) {
                    if ($request->shouldFinalize()) {
                        $promises[] = Workflow::executeActivity(
                            [FinalizeStagedBlobActivity::class, 'finalize'],
                            [$request],
                            $options
                        );
                    } else {
                        $promises[] = Workflow::executeActivity(
                            [CleanupStagedBlobActivity::class, 'cleanup'],
                            [$request],
                            $options
                        );
                    }
                }

                if ($promises !== []) {
                    yield Workflow::all($promises);
                }
            } else {
                // Fallback for synchronous test environments
                foreach ($batch->requests as $request) {
                    if ($request->shouldFinalize()) {
                        $this->finalizeActivity->finalize($request);
                    } else {
                        $this->cleanupActivity->cleanup($request);
                    }
                }
                yield null;
            }

            return null;
        });
    }
}
