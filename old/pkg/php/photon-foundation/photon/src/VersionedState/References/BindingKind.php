<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\References;

/**
 * Resolution strategy for a Reference.
 *
 *  - Live: resolve to the latest projection (Eloquent model). Suitable for
 *    high-traffic reads where the consumer follows the head of the target.
 *  - PinnedRevision: hydrate the target aggregate by replaying its event
 *    stream up to a specific aggregate_version.
 *  - PinnedTime: hydrate the target aggregate by replaying its event stream
 *    up to the events recorded at-or-before a specific timestamp.
 *  - Sample: resolve to a static record from the SampleManifest, used by
 *    demo modes / design-time previews where no real aggregate exists.
 */
enum BindingKind: string
{
    case Live = 'live';
    case PinnedRevision = 'pinned_revision';
    case PinnedTime = 'pinned_time';
    case Sample = 'sample';
}
