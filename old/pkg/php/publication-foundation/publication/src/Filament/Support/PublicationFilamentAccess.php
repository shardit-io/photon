<?php

declare(strict_types=1);

namespace Init\Publication\Filament\Support;

use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEntityRegistry;

final class PublicationFilamentAccess
{
    public function __construct(
        private readonly PhotonAuthorizer $authorizer,
        private readonly Request $request,
    ) {}

    public function canManageAnyPublication(?string $scopedEntityCode = null): bool
    {
        if (is_string($scopedEntityCode) && $scopedEntityCode !== '') {
            return $this->canManageEntity($scopedEntityCode);
        }

        return $this->canManageAll() || $this->allowedEntityCodes() !== [];
    }

    public function canManageRecord(Publication $publication): bool
    {
        return $this->canManageEntity($publication->entity_code);
    }

    /**
     * @return list<string>
     */
    public function allowedEntityCodes(): array
    {
        if ($this->canManageAll()) {
            return array_values(array_keys(PublicationEntityRegistry::all()));
        }

        $allowed = [];

        foreach (array_keys(PublicationEntityRegistry::all()) as $entityCode) {
            if ($this->canManageEntity($entityCode)) {
                $allowed[] = $entityCode;
            }
        }

        return $allowed;
    }

    /**
     * @return array<string, string>
     */
    public function entityOptions(): array
    {
        $options = PublicationEntityRegistry::options();

        if ($this->canManageAll()) {
            return $options;
        }

        return array_intersect_key($options, array_flip($this->allowedEntityCodes()));
    }

    public function canManageEntity(?string $entityCode): bool
    {
        if (! is_string($entityCode) || $entityCode === '') {
            return false;
        }

        return $this->canManageAll() || $this->canManage('publications.'.$entityCode);
    }

    private function canManageAll(): bool
    {
        return $this->canManage('publications');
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
