<?php

namespace Tests\Support;

use Init\Core\FeatureManager\FeatureManager;
use Init\Core\FeatureManager\FeatureStatus;

class TestFeatureManager extends FeatureManager
{
    /** @var array<string, FeatureStatus> */
    private static array $statuses = [];

    public static function set(string $feature, FeatureStatus $status): void
    {
        self::$statuses[$feature] = $status;
    }

    public static function reset(): void
    {
        self::$statuses = [];
    }

    protected function handleFeature(string $feature, FeatureStatus $status): bool
    {
        return (self::$statuses[$feature] ?? FeatureStatus::Active) === $status;
    }
}
