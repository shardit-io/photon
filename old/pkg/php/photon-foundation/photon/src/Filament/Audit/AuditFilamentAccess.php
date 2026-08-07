<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Audit;

use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;

final class AuditFilamentAccess
{
    public function __construct(
        private readonly PhotonAuthorizer $authorizer,
        private readonly Request $request,
    ) {}

    public function canManageAnyAuditLog(): bool
    {
        try {
            return $this->authorizer->canManage($this->request, 'audits');
        } catch (\Throwable) {
            return false;
        }
    }
}
