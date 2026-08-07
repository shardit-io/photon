<?php

declare(strict_types=1);

namespace Init\Photon\CodeGeneration\LegacyImporters;

use RuntimeException;

final class LegacyImporterTargetResolver
{
    public function resolve(string $packageRoot, ?string $providerClass = null): LegacyImporterPackageTarget
    {
        $normalizedRoot = realpath($packageRoot);

        if ($normalizedRoot === false || ! is_dir($normalizedRoot)) {
            throw new RuntimeException(sprintf(
                'Legacy importer target root [%s] does not exist.',
                $packageRoot,
            ));
        }

        $composerPath = $normalizedRoot.'/composer.json';

        if (! is_file($composerPath)) {
            throw new RuntimeException(sprintf(
                'Legacy importer target root [%s] does not contain a composer.json file.',
                $normalizedRoot,
            ));
        }

        $composer = json_decode((string) file_get_contents($composerPath), true);

        if (! is_array($composer)) {
            throw new RuntimeException(sprintf(
                'Legacy importer target composer.json [%s] is not valid JSON.',
                $composerPath,
            ));
        }

        $packageName = $this->requiredString($composer['name'] ?? null, 'composer.name');
        $autoload = $this->requiredMap($composer['autoload']['psr-4'] ?? null, 'autoload.psr-4');
        $resolvedProviderClass = $providerClass ?? $this->resolveProviderClass($composer);
        $sourceNamespace = $this->resolveNamespaceForClass($autoload, $resolvedProviderClass)
            ?? array_key_first($autoload);

        if (! is_string($sourceNamespace) || $sourceNamespace === '') {
            throw new RuntimeException(sprintf(
                'Legacy importer target composer.json [%s] does not define a usable source namespace.',
                $composerPath,
            ));
        }

        $sourcePath = $this->resolvePsr4Path($normalizedRoot, $autoload, $sourceNamespace);
        $providerPath = $this->resolveClassPath($normalizedRoot, $autoload, $resolvedProviderClass);
        $autoloadDev = is_array($composer['autoload-dev']['psr-4'] ?? null)
            ? $composer['autoload-dev']['psr-4']
            : [];
        $testNamespace = is_string(array_key_first($autoloadDev))
            ? (string) array_key_first($autoloadDev)
            : 'Tests\\';
        $testPath = $this->resolveTestPath($normalizedRoot, $autoloadDev, $testNamespace);

        return new LegacyImporterPackageTarget(
            packageName: $packageName,
            packageRoot: $normalizedRoot,
            sourceNamespace: $sourceNamespace,
            sourcePath: $sourcePath,
            testNamespace: $testNamespace,
            testPath: $testPath,
            providerClass: $resolvedProviderClass,
            providerPath: $providerPath,
        );
    }

    /**
     * @param  array<string, mixed>  $composer
     */
    private function resolveProviderClass(array $composer): string
    {
        $providers = $composer['extra']['laravel']['providers'] ?? null;

        if (! is_array($providers) || ! is_string($providers[0] ?? null) || $providers[0] === '') {
            throw new RuntimeException('Legacy importer target must define extra.laravel.providers[0] in composer.json.');
        }

        return $providers[0];
    }

    /**
     * @param  array<string, mixed>  $autoload
     */
    private function resolveNamespaceForClass(array $autoload, string $class): ?string
    {
        $matches = array_filter(
            array_keys($autoload),
            static fn (mixed $prefix): bool => is_string($prefix) && str_starts_with($class, $prefix),
        );

        if ($matches === []) {
            return null;
        }

        usort($matches, static fn (string $left, string $right): int => strlen($right) <=> strlen($left));

        return $matches[0];
    }

    /**
     * @param  array<string, mixed>  $autoload
     */
    private function resolvePsr4Path(string $packageRoot, array $autoload, string $namespace): string
    {
        return $this->normalizePath(
            $packageRoot,
            $this->requiredString($autoload[$namespace] ?? null, 'autoload.psr-4 path'),
        );
    }

    /**
     * @param  array<string, mixed>  $autoload
     */
    private function resolveClassPath(string $packageRoot, array $autoload, string $class): string
    {
        $namespace = $this->resolveNamespaceForClass($autoload, $class);

        if ($namespace === null) {
            throw new RuntimeException(sprintf(
                'Unable to resolve provider class [%s] from the target autoload map.',
                $class,
            ));
        }

        $basePath = $this->normalizePath(
            $packageRoot,
            $this->requiredString($autoload[$namespace] ?? null, 'autoload.psr-4 path'),
        );
        $relativeClass = substr($class, strlen($namespace));

        return $basePath.'/'.str_replace('\\', '/', $relativeClass).'.php';
    }

    /**
     * @param  array<string, mixed>  $autoloadDev
     */
    private function resolveTestPath(string $packageRoot, array $autoloadDev, string $namespace): string
    {
        $relativePath = $autoloadDev[$namespace] ?? 'tests/';

        if (! is_string($relativePath) || $relativePath === '') {
            $relativePath = 'tests/';
        }

        return $this->normalizePath($packageRoot, $relativePath);
    }

    private function requiredString(mixed $value, string $key): string
    {
        if (! is_string($value) || trim($value) === '') {
            throw new RuntimeException(sprintf(
                'Legacy importer target is missing required composer field [%s].',
                $key,
            ));
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function requiredMap(mixed $value, string $key): array
    {
        if (! is_array($value) || $value === []) {
            throw new RuntimeException(sprintf(
                'Legacy importer target is missing required composer field [%s].',
                $key,
            ));
        }

        return $value;
    }

    private function normalizePath(string $root, string $relativePath): string
    {
        return rtrim($root.'/'.trim($relativePath, '/'), '/');
    }
}
