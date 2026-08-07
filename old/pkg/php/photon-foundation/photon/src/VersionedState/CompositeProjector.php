<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Rebuild-oriented projector base for denormalized read models fed by more
 * than one aggregate stream.
 *
 * Subclasses define two things only:
 *  - which projection keys are affected by a given event
 *  - how to deterministically rebuild the rows owned by one key
 *
 * Live dispatch uses the standard processed-event marker via Projector::once()
 * so duplicate event delivery does not re-run the rebuild. Replay ignores
 * the marker on purpose: blue-green rebuilds must be able to truncate the
 * projection rows and replay history without first clearing dedupe markers.
 */
abstract class CompositeProjector extends Projector
{
    final public function on(Event $event): void
    {
        $keys = $this->normalizeProjectionKeys($this->resolveAffectedProjectionKeys($event));

        if ($keys === []) {
            return;
        }

        if ($this->isReplaying()) {
            $this->rebuildAffectedProjectionKeys($keys, $event);

            return;
        }

        $this->once($event, function () use ($keys, $event): void {
            $this->rebuildAffectedProjectionKeys($keys, $event);
        });
    }

    /**
     * @return iterable<int|string>
     */
    abstract protected function resolveAffectedProjectionKeys(Event $event): iterable;

    protected function rebuildAffectedProjectionKey(int|string $key, Event $event): void
    {
        $this->rebuildProjectionForKey($key);
    }

    abstract protected function rebuildProjectionForKey(int|string $key): void;

    /**
     * @param  iterable<int|string>  $keys
     * @return list<int|string>
     */
    protected function normalizeProjectionKeys(iterable $keys): array
    {
        $normalized = [];

        foreach ($keys as $key) {
            $normalized[(string) $key] = $key;
        }

        return array_values($normalized);
    }

    /**
     * @param  list<int|string>  $keys
     */
    private function rebuildAffectedProjectionKeys(array $keys, Event $event): void
    {
        foreach ($keys as $key) {
            $this->rebuildAffectedProjectionKey($key, $event);
        }
    }
}
