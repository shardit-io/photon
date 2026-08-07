<?php

declare(strict_types=1);

namespace Init\Photon\CodeGeneration\LegacyImporters;

use RuntimeException;

final class LegacyImporterProviderEditor
{
    public function registerCommand(string $providerPath, string $commandClass): string
    {
        if (! is_file($providerPath)) {
            throw new RuntimeException(sprintf(
                'Unable to update provider registration because [%s] does not exist.',
                $providerPath,
            ));
        }

        $contents = (string) file_get_contents($providerPath);
        $contents = $this->ensureUseStatement($contents, $commandClass);

        return $this->ensureHasCommandCall($contents, $commandClass, $providerPath);
    }

    private function ensureUseStatement(string $contents, string $commandClass): string
    {
        $useLine = 'use '.$commandClass.';';

        if (str_contains($contents, $useLine)) {
            return $contents;
        }

        if (preg_match('/^namespace\s+[^;]+;\R\R((?:use\s+[^\n]+;\R)*)/m', $contents, $matches, PREG_OFFSET_CAPTURE) !== 1) {
            throw new RuntimeException('Unable to locate the provider namespace block for command registration.');
        }

        $useBlock = $matches[1][0];
        $insertAt = $matches[1][1] + strlen($useBlock);

        return substr($contents, 0, $insertAt)
            .$useLine."\n"
            .substr($contents, $insertAt);
    }

    private function ensureHasCommandCall(string $contents, string $commandClass, string $providerPath): string
    {
        $shortClass = substr($commandClass, strrpos($commandClass, '\\') + 1);

        if (
            str_contains($contents, '->hasCommand('.$shortClass.'::class)')
            || str_contains($contents, '->hasCommand('.$commandClass.'::class)')
        ) {
            return $contents;
        }

        if (
            preg_match(
                '/(\$package\s*(?:\R\s*->[^;]+)+)(;)/m',
                $contents,
                $matches,
                PREG_OFFSET_CAPTURE,
            ) !== 1
        ) {
            throw new RuntimeException(sprintf(
                'Unable to locate the PackageTools command chain in [%s].',
                $providerPath,
            ));
        }

        $chain = $matches[1][0];
        $offset = $matches[1][1];
        $replacement = $chain."\n            ->hasCommand(".$shortClass.'::class)';

        return substr($contents, 0, $offset)
            .$replacement
            .substr($contents, $offset + strlen($chain));
    }
}
