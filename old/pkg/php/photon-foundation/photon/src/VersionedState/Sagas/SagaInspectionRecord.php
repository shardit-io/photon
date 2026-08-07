<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Sagas;

use Init\Photon\VersionedState\Audit\AuditEntry;

final readonly class SagaInspectionRecord
{
    public function __construct(
        public SagaStartView $saga,
        public ?AuditEntry $startEvent,
    ) {}
}
