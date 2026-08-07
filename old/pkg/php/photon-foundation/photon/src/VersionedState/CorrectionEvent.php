<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Base for correction events — appended to fix payload of a prior event
 * without mutating the immutable log. Does not advance aggregate version
 * (per ADR-0008).
 */
abstract class CorrectionEvent extends Event implements DoesNotIncrementAggregateVersion {}
