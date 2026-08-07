<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Init\Photon\VersionedState\ReleasePreviewDefinition;

final class DraftAwareProjectionRegistry
{
    /** @var array<string, DraftAwareProjectionRegistration> */
    private array $registrations = [];

    public function register(DraftAwareProjectionRegistration $registration): void
    {
        $this->registrations[$registration->aggregateType] = $registration;
    }

    public function for(string $aggregateType): ?DraftAwareProjectionRegistration
    {
        return $this->registrations[$aggregateType] ?? null;
    }

    public function releasePreviewFor(string $aggregateType): ?ReleasePreviewDefinition
    {
        return $this->for($aggregateType)?->releasePreview;
    }

    /**
     * @return array<string, DraftAwareProjectionRegistration>
     */
    public function all(): array
    {
        return $this->registrations;
    }
}
