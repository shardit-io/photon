<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Debug;

trait BuildsFallbackDebugUrl
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    protected static function fallbackUrl(string $path, array $parameters = []): string
    {
        $filtered = array_filter(
            $parameters,
            static fn (mixed $value): bool => $value !== null && $value !== [],
        );
        $query = http_build_query($filtered);

        return $query === '' ? $path : sprintf('%s?%s', $path, $query);
    }
}
