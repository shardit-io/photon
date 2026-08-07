<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Operations;

use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\VersionedState\Operations\OperationView;

final class OperationFilamentAccess
{
    public function __construct(
        private readonly PhotonAuthorizer $authorizer,
        private readonly Request $request,
    ) {}

    public function canManageAnyOperation(): bool
    {
        return $this->canManage('operations');
    }

    public function canManageRecord(OperationView $record): bool
    {
        return $this->canManageAnyOperation();
    }

    private function canManage(string $documentKey): bool
    {
        try {
            return $this->authorizer->canManage($this->request, $documentKey);
        } catch (\Throwable) {
            return false;
        }
    }
}
