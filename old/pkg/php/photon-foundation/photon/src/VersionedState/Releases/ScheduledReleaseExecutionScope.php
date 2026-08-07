<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

final class ScheduledReleaseExecutionScope
{
    public const string SYSTEM_ACTOR = 'PhotonScheduledReleaseWorkflow:system';

    private static bool $active = false;

    public static function scope(\Closure $work): mixed
    {
        $previous = self::$active;
        self::$active = true;

        try {
            return $work();
        } finally {
            self::$active = $previous;
        }
    }

    public static function actor(): ?string
    {
        return self::$active ? self::SYSTEM_ACTOR : null;
    }
}
