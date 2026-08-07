<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

final class BulkOperationCommandHandler
{
    public function __construct(
        private readonly BulkOperationExecutor $executor,
    ) {}

    public function handle(BulkOperationCommand $command): BulkOperationResult
    {
        return $this->executor->run($command);
    }
}
