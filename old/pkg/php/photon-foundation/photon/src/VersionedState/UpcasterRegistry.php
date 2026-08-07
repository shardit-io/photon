<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Init\Photon\VersionedState\Exceptions\DuplicateUpcasterException;
use Init\Photon\VersionedState\Exceptions\MissingUpcasterException;

/**
 * Registry of payload upcasters keyed by (event_type, fromVersion).
 *
 * Single forward hop per slot; multi-hop migration is the registry composing
 * registered hops in order. EventStore consults the registry transparently
 * on read so callers never see legacy payload shapes.
 *
 * Fail-fast invariants:
 * - duplicate registration for the same (event_type, fromVersion) raises
 *   DuplicateUpcasterException at boot time;
 * - a missing hop in the requested chain raises MissingUpcasterException at
 *   read time, naming the exact event_type + hop;
 * - stored schema_version greater than the requested target raises
 *   MissingUpcasterException::downcastForbidden — downcasting is not a v1
 *   feature.
 */
final class UpcasterRegistry
{
    /** @var array<string, array<int, Upcaster>> */
    private array $hops = [];

    public function register(string $eventType, int $fromVersion, Upcaster $upcaster): void
    {
        if (isset($this->hops[$eventType][$fromVersion])) {
            throw DuplicateUpcasterException::forSlot($eventType, $fromVersion);
        }

        $this->hops[$eventType][$fromVersion] = $upcaster;
    }

    /**
     * Apply the (fromVersion → toVersion) chain to $payload.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function upcast(string $eventType, array $payload, int $fromVersion, int $toVersion): array
    {
        return $this->upcastEnvelope($eventType, $payload, [], $fromVersion, $toVersion)['payload'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $metadata
     * @return array{payload: array<string, mixed>, metadata: array<string, mixed>}
     */
    public function upcastEnvelope(
        string $eventType,
        array $payload,
        array $metadata,
        int $fromVersion,
        int $toVersion,
    ): array {
        if ($fromVersion === $toVersion) {
            return [
                'payload' => $payload,
                'metadata' => $metadata,
            ];
        }

        if ($fromVersion > $toVersion) {
            throw MissingUpcasterException::downcastForbidden($eventType, $fromVersion, $toVersion);
        }

        for ($v = $fromVersion; $v < $toVersion; $v++) {
            $upcaster = $this->hops[$eventType][$v] ?? null;
            if ($upcaster === null) {
                throw MissingUpcasterException::forHop($eventType, $v, $toVersion);
            }
            $payloadBefore = $payload;
            $payload = $upcaster->upcast($payload, $v);

            if ($upcaster instanceof UpcastsMetadata) {
                $metadata = $upcaster->upcastMetadata($metadata, $payloadBefore, $payload, $v);
            }
        }

        return [
            'payload' => $payload,
            'metadata' => $metadata,
        ];
    }

    public function hasHop(string $eventType, int $fromVersion): bool
    {
        return isset($this->hops[$eventType][$fromVersion]);
    }
}
