<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Support;

interface DocumentBodyBackfillProjectionRepairCoordinator
{
    public function repairIfStillCurrent(DocumentBodyBackfillProjectionRepair $repair, int $appendOrder): bool;
}
