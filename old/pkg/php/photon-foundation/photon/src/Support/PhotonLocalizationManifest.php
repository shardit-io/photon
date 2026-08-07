<?php

namespace Init\Photon\Support;

final class PhotonLocalizationManifest
{
    /**
     * @var array<string, array{localized: list<string>, shared: list<string>}>|null
     */
    protected ?array $manifest = null;

    public function __construct(
        protected ?string $manifestPath = null,
    ) {
        $this->manifestPath ??= dirname(__DIR__, 2) . '/resources/photon-localization-manifest.json';
    }

    /**
     * @return array{localized: list<string>, shared: list<string>}|null
     */
    public function schemaFor(string $module, string $type): ?array
    {
        return $this->manifest()[$this->blockKey($module, $type)] ?? null;
    }

    public function modeFor(string $module, string $type, string $path): ?string
    {
        $schema = $this->schemaFor($module, $type);

        if ($schema === null) {
            return null;
        }

        $normalizedPath = $this->normalizePath($path);

        if ($normalizedPath === '') {
            return null;
        }

        if ($this->matches($schema['localized'], $normalizedPath)) {
            return 'localized';
        }

        if ($this->matches($schema['shared'], $normalizedPath)) {
            return 'shared';
        }

        return null;
    }

    /**
     * @return array<string, array{localized: list<string>, shared: list<string>}>
     */
    protected function manifest(): array
    {
        if ($this->manifest !== null) {
            return $this->manifest;
        }

        $payload = [];

        if (is_string($this->manifestPath) && is_file($this->manifestPath)) {
            $decoded = json_decode((string) file_get_contents($this->manifestPath), true);

            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        $configuredPayload = config('photon.localization_manifest', []);

        if (is_array($configuredPayload) && $configuredPayload !== []) {
            $payload = array_replace_recursive($payload, $configuredPayload);
        }

        $manifest = [];

        foreach ($payload as $blockKey => $schema) {
            if (! is_string($blockKey) || ! is_array($schema)) {
                continue;
            }

            $manifest[$blockKey] = [
                'localized' => $this->normalizePathList($schema['localized'] ?? []),
                'shared' => $this->normalizePathList($schema['shared'] ?? []),
            ];
        }

        return $this->manifest = $manifest;
    }

    protected function blockKey(string $module, string $type): string
    {
        return trim($module) . '::' . trim($type);
    }

    /**
     * @param mixed $paths
     * @return list<string>
     */
    protected function normalizePathList(mixed $paths): array
    {
        if (! is_array($paths)) {
            return [];
        }

        $normalized = [];

        foreach ($paths as $path) {
            if (! is_string($path)) {
                continue;
            }

            $normalizedPath = $this->normalizePath($path);

            if ($normalizedPath === '') {
                continue;
            }

            $normalized[$normalizedPath] = $normalizedPath;
        }

        $values = array_values($normalized);
        usort($values, static fn (string $left, string $right): int => strlen($right) <=> strlen($left));

        return $values;
    }

    protected function normalizePath(string $path): string
    {
        return trim($path, '. ');
    }

    /**
     * @param list<string> $patterns
     */
    protected function matches(array $patterns, string $path): bool
    {
        foreach ($patterns as $pattern) {
            if ($pattern === $path) {
                return true;
            }
        }

        foreach ($patterns as $pattern) {
            if (! str_contains($pattern, '*')) {
                continue;
            }

            $regex = '/^' . str_replace('\*', '[^.]+', preg_quote($pattern, '/')) . '$/';

            if (preg_match($regex, $path) === 1) {
                return true;
            }
        }

        return false;
    }
}
