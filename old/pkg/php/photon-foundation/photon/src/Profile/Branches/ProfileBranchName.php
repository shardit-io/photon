<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Branches;

final class ProfileBranchName
{
    public const MAIN = 'main';

    private const SAFE_ASCII_PATTERN = '/\A[0-9A-Za-z._ -]+\z/';

    public static function normalize(string $name): string
    {
        $normalized = preg_replace('/^\s+|\s+$/u', '', $name);

        return is_string($normalized) ? $normalized : $name;
    }

    public static function isBlank(string $name): bool
    {
        return self::normalize($name) === '';
    }

    public static function isReservedMain(string $name): bool
    {
        $normalized = self::normalize($name);

        return $normalized !== '' && strtolower($normalized) === self::MAIN;
    }

    public static function isSafeAscii(string $name): bool
    {
        $normalized = self::normalize($name);

        return $normalized !== '' && preg_match(self::SAFE_ASCII_PATTERN, $normalized) === 1;
    }
}
