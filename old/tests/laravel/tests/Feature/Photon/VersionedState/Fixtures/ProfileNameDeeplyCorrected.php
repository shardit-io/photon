<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

/**
 * Subclass of ProfileNameCorrected — itself a CorrectionEvent subclass —
 * used to pin marker inheritance through more than one level (ADR-0008).
 */
final class ProfileNameDeeplyCorrected extends ProfileNameCorrected
{
    public static function schemaVersion(): int
    {
        return 1;
    }
}
