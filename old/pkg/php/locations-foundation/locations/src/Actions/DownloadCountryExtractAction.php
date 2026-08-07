<?php

namespace Init\Locations\Actions;

use Illuminate\Support\Facades\Http;
use Init\Locations\Contracts\CountryLocationProfile;
use RuntimeException;

class DownloadCountryExtractAction
{
    public function execute(CountryLocationProfile $profile, ?string $url = null, ?string $targetPath = null): string
    {
        $countryCode = strtoupper($profile->code());
        $url ??= (string) config("locations.countries.{$countryCode}.extract_url", $profile->extractUrl());

        if ($targetPath === null) {
            $targetPath = $this->resolveTargetPath($countryCode, $url);
        }

        $directory = dirname($targetPath);

        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException(sprintf('Unable to create directory "%s".', $directory));
        }

        $response = Http::withHeaders([
            'User-Agent' => (string) config('locations.user_agent', 'init-locations/1.0'),
            'Accept-Language' => (string) config('locations.accept_language', 'ru,en;q=0.9'),
        ])
            ->timeout((int) config('locations.download_timeout', 1800))
            ->sink($targetPath)
            ->get($url);

        if (! $response->successful()) {
            @unlink($targetPath);

            throw new RuntimeException(sprintf('Unable to download OSM extract from "%s". HTTP %s.', $url, $response->status()));
        }

        $this->writeMetadata($targetPath, [
            'url' => $url,
            'downloaded_at' => now()->toIso8601String(),
            'etag' => $this->normalizeString($response->header('ETag')),
            'last_modified' => $this->normalizeString($response->header('Last-Modified')),
            'content_length' => $this->normalizeInteger($response->header('Content-Length')),
            'file_size' => filesize($targetPath) ?: null,
        ]);

        return $targetPath;
    }

    private function resolveTargetPath(string $countryCode, string $url): string
    {
        $basename = basename(parse_url($url, PHP_URL_PATH) ?: strtolower($countryCode) . '.osm.pbf');

        return rtrim((string) config('locations.storage_path'), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . strtolower($countryCode)
            . DIRECTORY_SEPARATOR . $basename;
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function writeMetadata(string $targetPath, array $metadata): void
    {
        file_put_contents(
            $targetPath . '.meta.json',
            json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        );
    }

    private function normalizeString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = trim($value);

        return $normalized === '' ? null : $normalized;
    }

    private function normalizeInteger(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        return null;
    }
}
