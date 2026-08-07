<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

use Init\Photon\Filament\Bulk\BulkActionReversibility;

interface ClassifiesReversibility
{
    public static function reversibility(): BulkActionReversibility;
}
