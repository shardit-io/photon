<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Sagas;

use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\VersionedState\Sagas\SagaStartView;

final class SagaFilamentAccess
{
    public function __construct(
        private readonly PhotonAuthorizer $authorizer,
        private readonly Request $request,
    ) {}

    public function canManageAnySaga(): bool
    {
        return $this->canManage('sagas');
    }

    public function canManageRecord(SagaStartView $record): bool
    {
        return $this->canManageAnySaga();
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
