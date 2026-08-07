<?php

namespace Init\Locations\Actions;

use Illuminate\Support\Facades\Http;
use Init\Locations\Contracts\CountryLocationProfile;
use Throwable;

class InspectCountryExtractAction
{
    /**
     * @return array{
     *     country_code: string,
     *     url: string,
     *     target_path: string,
     *     metadata_path: string,
     *     exists: bool,
     *     local: array<string, mixed>,
     *     remote: array<string, mixed>,
     *     is_same_version: ?bool,
     *     has_remote_change: ?bool,
     *     comparison_basis: ?string,
     * }
     */
    public function execute(CountryLocationProfile $profile, ?string $url = null, ?string $targetPath = null): array
    {
        $countryCode = strtoupper($profile->code());
        $url ??= (string) config("locations.countries.{$countryCode}.extract_url", $profile->extractUrl());
        $targetPath ??= $this->resolveTargetPath($countryCode, $url);
        $metadataPath = $this->metadataPath($targetPath);

        $exists = is_file($targetPath);
        $localMetadata = $this->loadLocalMetadata($metadataPath);
        $remoteMetadata = $this->fetchRemoteMetadata($url);

        $local = [
            'size' => $exists ? (filesize($targetPath) ?: null) : null,
            'downloaded_at' => $localMetadata['downloaded_at'] ?? null,
            'etag' => $this->normalizeString($localMetadata['etag'] ?? null),
            'last_modified' => $this->normalizeString($localMetadata['last_modified'] ?? null),
            'content_length' => $this->normalizeInteger($localMetadata['content_length'] ?? null),
        ];

        [$isSameVersion, $hasRemoteChange, $comparisonBasis] = $this->compareVersions(
            exists: $exists,
            local: $local,
            remote: $remoteMetadata,
        );

        return [
            'country_code' => $countryCode,
            'url' => $url,
            'target_path' => $targetPath,
            'metadata_path' => $metadataPath,
            'exists' => $exists,
            'local' => $local,
            'remote' => $remoteMetadata,
            'is_same_version' => $isSameVersion,
            'has_remote_change' => $hasRemoteChange,
            'comparison_basis' => $comparisonBasis,
        ];
    }

    private function resolveTargetPath(string $countryCode, string $url): string
    {
        $basename = basename(parse_url($url, PHP_URL_PATH) ?: strtolower($countryCode) . '.osm.pbf');

        return rtrim((string) config('locations.storage_path'), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . strtolower($countryCode)
            . DIRECTORY_SEPARATOR . $basename;
    }

    private function metadataPath(string $targetPath): string
    {
        return $targetPath . '.meta.json';
    }

    /**
     * @return array<string, mixed>
     */
    private function loadLocalMetadata(string $metadataPath): array
    {
        if (! is_file($metadataPath)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($metadataPath), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchRemoteMetadata(string $url): array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => (string) config('locations.user_agent', 'init-locations/1.0'),
                'Accept-Language' => (string) config('locations.accept_language', 'ru,en;q=0.9'),
            ])
                ->timeout((int) config('locations.remote_probe_timeout', 20))
                ->head($url);

            if (! $response->successful()) {
                return [
                    'available' => false,
                    'status' => $response->status(),
                ];
            }

            return [
                'available' => true,
                'status' => $response->status(),
                'etag' => $this->normalizeString($response->header('ETag')),
                'last_modified' => $this->normalizeString($response->header('Last-Modified')),
                'content_length' => $this->normalizeInteger($response->header('Content-Length')),
            ];
        } catch (Throwable $e) {
            return [
                'available' => false,
                'status' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param array<string, mixed> $local
     * @param array<string, mixed> $remote
     * @return array{0: ?bool, 1: ?bool, 2: ?string}
     */
    private function compareVersions(bool $exists, array $local, array $remote): array
    {
        if (! $exists || ! ($remote['available'] ?? false)) {
            return [null, null, null];
        }

        $localEtag = $this->normalizeString($local['etag'] ?? null);
        $remoteEtag = $this->normalizeString($remote['etag'] ?? null);

        if ($localEtag !== null && $remoteEtag !== null) {
            $same = $localEtag === $remoteEtag;

            return [$same, ! $same, 'etag'];
        }

        $localLastModified = $this->normalizeString($local['last_modified'] ?? null);
        $remoteLastModified = $this->normalizeString($remote['last_modified'] ?? null);
        $localContentLength = $this->normalizeInteger($local['content_length'] ?? null);
        $remoteContentLength = $this->normalizeInteger($remote['content_length'] ?? null);

        if ($localLastModified !== null && $remoteLastModified !== null) {
            $same = $localLastModified === $remoteLastModified;

            if ($same && $localContentLength !== null && $remoteContentLength !== null) {
                $same = $localContentLength === $remoteContentLength;
            }

            return [$same, ! $same, 'last-modified'];
        }

        if ($localContentLength !== null && $remoteContentLength !== null && $localContentLength !== $remoteContentLength) {
            return [false, true, 'content-length'];
        }

        return [null, null, null];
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
