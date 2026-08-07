<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Support;

final class ProfileAggregateId
{
    private const CANONICAL_UUID_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/';

    public static function normalize(string $aggregateId): string
    {
        $normalized = preg_replace('/^\s+|\s+$/u', '', $aggregateId);

        return is_string($normalized) ? $normalized : $aggregateId;
    }

    public static function isBlank(string $aggregateId): bool
    {
        return self::normalize($aggregateId) === '';
    }

    public static function hasExactFormatting(string $aggregateId): bool
    {
        $normalized = self::normalize($aggregateId);

        return $normalized !== '' && $normalized === $aggregateId;
    }

    public static function isCanonicalLowercaseUuid(string $aggregateId): bool
    {
        return preg_match(self::CANONICAL_UUID_PATTERN, $aggregateId) === 1;
    }
}
