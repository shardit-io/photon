<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Aggregates;

use Init\Photon\Pages\Events\DocumentBodyApplied;
use Init\Photon\Pages\Events\DocumentBodyProvisioned;
use Init\Photon\VersionedState\Inspection\InspectableAggregateState;
use Init\Photon\VersionedState\NoConcurrencyControl;

final class DocumentBody extends Page implements InspectableAggregateState, NoConcurrencyControl
{
    public const TYPE = 'document_body';

    /**
     * @var array<string, array<string, scalar>>
     */
    private array $localeSnapshots = [];

    private bool $exists = false;

    /**
     * @return array<string, array<string, scalar>>
     */
    public function localeSnapshots(): array
    {
        return $this->localeSnapshots;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    public function toInspectionState(): array
    {
        return [
            'exists' => $this->exists,
            'locale_snapshots' => $this->localeSnapshots,
        ];
    }

    protected function applyDocumentBodyProvisioned(DocumentBodyProvisioned $event): void
    {
        $this->exists = true;
    }

    protected function applyDocumentBodyApplied(DocumentBodyApplied $event): void
    {
        $this->localeSnapshots[$event->locale()] = $event->descriptor()->toArray();
        $this->exists = true;
    }
}
