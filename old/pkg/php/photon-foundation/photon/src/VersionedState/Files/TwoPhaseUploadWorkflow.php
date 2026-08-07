<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files;

use Init\Photon\VersionedState\Temporal\PhotonWorkflow;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;

class TwoPhaseUploadWorkflow extends PhotonWorkflow
{
    public function __construct(
        private readonly FinalizeStagedBlobActivity $finalizeActivity,
        private readonly CleanupStagedBlobActivity $cleanupActivity,
    ) {}

    #[WorkflowMethod]
    public function execute(WorkflowContext $context, TwoPhaseUploadRequest $request): ?PermanentBlobReference
    {
        return WorkflowContext::scope($context, function () use ($request): ?PermanentBlobReference {
            if ($request->shouldFinalize()) {
                return $this->finalizeActivity->finalize($request);
            }

            $this->cleanupActivity->cleanup($request);

            return null;
        });
    }
}
