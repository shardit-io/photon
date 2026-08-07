<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Audit;

final class ComplianceExportConsoleAccess
{
    public function __construct(private readonly bool $allowed) {}

    public function canExport(): bool
    {
        return $this->allowed;
    }
}
