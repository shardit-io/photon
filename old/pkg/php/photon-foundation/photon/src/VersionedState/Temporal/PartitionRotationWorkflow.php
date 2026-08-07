<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal;

use Init\Photon\VersionedState\Async\PartitionManager;

final class PartitionRotationWorkflow extends PhotonWorkflow
{
    public function __construct(
        private readonly PartitionManager $partitions,
    ) {}

    #[WorkflowMethod]
    public function run(WorkflowContext $context): \Generator
    {
        WorkflowContext::scope($context, function (): void {
            $this->partitions->rotate();
        });

        if (false) {
            yield null;
        }
    }
}
