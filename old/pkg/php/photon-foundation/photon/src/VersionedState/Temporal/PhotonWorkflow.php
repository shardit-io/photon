<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal;

/**
 * Marker base class for every Photon-orchestrated Temporal workflow.
 *
 * Concrete workflows declare their entrypoint with a #[WorkflowMethod]
 * attribute (per Temporal PHP SDK conventions). The mandatory shape contract
 * — WorkflowContext as the FIRST parameter — is enforced by the
 * WorkflowEntrypointContextRule PHPStan rule shipped with this package, NOT
 * by an abstract method signature: Temporal discovers workflow methods via
 * attributes with arbitrary signatures, and a fixed signature here would
 * break SDK ergonomics.
 *
 * Subclasses gain no shared behavior from this base; it exists purely so the
 * lint rule has a stable static target to walk.
 */
abstract class PhotonWorkflow
{
}
