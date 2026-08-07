<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Releases;

use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\VersionedState\Releases\ReleaseView;

final class ReleaseFilamentAccess
{
    public function __construct(
        private readonly PhotonAuthorizer $authorizer,
        private readonly Request $request,
    ) {}

    public function canManageAnyRelease(): bool
    {
        return $this->canManage('releases');
    }

    public function canManageRecord(ReleaseView $record): bool
    {
        return $this->canManageAnyRelease();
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
