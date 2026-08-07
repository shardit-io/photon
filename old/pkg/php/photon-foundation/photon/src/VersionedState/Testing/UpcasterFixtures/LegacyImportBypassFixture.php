<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\UpcasterFixtures;

final class LegacyImportBypassFixture extends AbstractSkippedUpcasterFixture
{
    public function name(): string
    {
        return 'legacy_import_current_schema';
    }

    public function eventType(): string
    {
        return 'legacy-import';
    }

    public function fromVersion(): int
    {
        return 0;
    }

    public function toVersion(): int
    {
        return 0;
    }

    protected function skipReason(): string
    {
        return 'Legacy-import events are written at the current schema version and bypass the upcaster chain by contract.';
    }
}
