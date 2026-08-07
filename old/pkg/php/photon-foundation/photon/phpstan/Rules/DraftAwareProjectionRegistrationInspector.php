<?php

declare(strict_types=1);

namespace Init\Photon\PhpStan\Rules;

use Init\Photon\CodeGeneration\Aggregates\GeneratedAggregateRegistryEditor;

final class DraftAwareProjectionRegistrationInspector
{
    /**
     * @return array<string, true>
     */
    public function registeredProjectionClasses(string $packageRoot): array
    {
        $classes = [];
        $manifestPath = $packageRoot.'/src/Generated/generated_aggregates.php';

        if (is_file($manifestPath)) {
            $definitions = (new GeneratedAggregateRegistryEditor())->load($manifestPath);

            foreach ($definitions as $definition) {
                $projection = $definition['projection'] ?? null;

                if (is_string($projection) && $projection !== '') {
                    $classes[$projection] = true;
                }
            }
        }

        $rootServiceProviderPath = $packageRoot.'/src/RootServiceProvider.php';

        if (!is_file($rootServiceProviderPath)) {
            return $classes;
        }

        $contents = (string) file_get_contents($rootServiceProviderPath);

        if (!str_contains($contents, 'DraftAwareProjectionRegistration')) {
            return $classes;
        }

        if (preg_match_all('/projectionClass:\s*([A-Za-z0-9_\\\\]+)::class/', $contents, $matches) !== false) {
            foreach ($matches[1] as $className) {
                if (is_string($className) && $className !== '') {
                    $classes[ltrim($className, '\\')] = true;
                }
            }
        }

        return $classes;
    }

    public function referencesDraftPayload(string $file): bool
    {
        if (!is_file($file)) {
            return false;
        }

        return str_contains((string) file_get_contents($file), 'draft_payload');
    }
}
