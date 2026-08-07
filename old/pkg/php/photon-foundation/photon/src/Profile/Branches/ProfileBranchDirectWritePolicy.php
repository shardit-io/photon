<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Branches;

final class ProfileBranchDirectWritePolicy
{
    public const ALLOWED = 'allowed';

    public const FORBIDDEN = 'forbidden';

    public static function normalizeForRead(mixed $value): string
    {
        return match (self::normalizeToken($value)) {
            'allow', self::ALLOWED => self::ALLOWED,
            'deny', 'denied', 'forbid', self::FORBIDDEN => self::FORBIDDEN,
            default => self::FORBIDDEN,
        };
    }

    public static function normalizeForStorage(mixed $value): string
    {
        return match (self::normalizeToken($value)) {
            'allow', self::ALLOWED => self::ALLOWED,
            'deny', 'denied', 'forbid', self::FORBIDDEN => self::FORBIDDEN,
            default => throw new \InvalidArgumentException(sprintf(
                'Unsupported profile branch direct-write policy [%s].',
                self::describe($value),
            )),
        };
    }

    /**
     * @return list<string>
     */
    public static function canonicalValues(): array
    {
        return [
            self::ALLOWED,
            self::FORBIDDEN,
        ];
    }

    private static function normalizeToken(mixed $value): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        return strtolower(trim((string) $value));
    }

    private static function describe(mixed $value): string
    {
        if (! is_scalar($value)) {
            return get_debug_type($value);
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? '(empty)' : $normalized;
    }
}
