<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\References;

/**
 * Immutable read model for a row in the photon_references projection.
 *
 * Generic phpdoc convention — annotate the target type at the call site to
 * carry static information into IDEs / PHPStan / Psalm:
 *
 *   /** @var Reference<\App\Models\Publication> $ref *\/
 *
 * The runtime type of `$resolver->resolve($ref)` is determined by the
 * Binding kind:
 *  - Live              → the registered Eloquent model instance, or null
 *  - PinnedRevision    → the target Aggregate replayed to the pinned version
 *  - PinnedTime        → the target Aggregate replayed at the pinned time
 *  - Sample            → the matching SampleManifest record (array | object)
 *
 * Reference itself is event-sourced (ReferenceCreated/Updated/Removed) and
 * projected into photon_references by ReferenceProjector; this VO is the
 * read-side shape callers operate on.
 *
 * @template TTarget
 */
final class Reference
{
    public function __construct(
        public readonly string $referenceId,
        public readonly string $sourceAggregateType,
        public readonly string $sourceAggregateId,
        public readonly ?string $targetAggregateType,
        public readonly ?string $targetAggregateId,
        public readonly Binding $binding,
    ) {}
}
