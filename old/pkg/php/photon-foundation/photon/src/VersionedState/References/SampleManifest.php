<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\References;

/**
 * Static lookup table for Sample bindings: sample_id → arbitrary record
 * (array or object). Used by ReferenceResolver to resolve Sample references
 * in demo modes / design-time previews where no real aggregate exists.
 *
 * Missing sample_id returns null — the resolver propagates that as a
 * dangling sample.
 */
final class SampleManifest
{
    /** @var array<string, mixed> */
    private array $records = [];

    public function set(string $sampleId, mixed $record): void
    {
        $this->records[$sampleId] = $record;
    }

    public function get(string $sampleId): mixed
    {
        return $this->records[$sampleId] ?? null;
    }

    public function has(string $sampleId): bool
    {
        return array_key_exists($sampleId, $this->records);
    }
}
