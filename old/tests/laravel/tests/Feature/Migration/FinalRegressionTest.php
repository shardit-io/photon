<?php

declare(strict_types=1);

it('keeps both Laravel consumer app trees green under the shared direct-write rule', function (): void {
    foreach (consumerLaravelRoots() as $root) {
        $config = file_get_contents($root.'/phpstan.neon');

        expect($config)->toBeString()
            ->and($config)->toContain('vendor/init/photon/phpstan.neon')
            ->and($config)->toContain("\n        - app\n")
            ->and($config)->not->toContain("\n        - bootstrap\n")
            ->and($config)->not->toContain("\n        - config\n")
            ->and($config)->not->toContain("\n        - database\n")
            ->and($config)->not->toContain("\n        - resources\n")
            ->and($config)->not->toContain("\n        - routes\n");

        $result = analyseConsumerPhpStan($root);

        expect($result['exitCode'])->toBe(0)
            ->and(consumerRuleMessages($result['report']))->toBe([]);
    }
});

it('keeps the legacy profile hydrator out of the active app and package code paths', function (): void {
    expect(activeCodeReferences('WebsiteProfileVersionedRepositoryHydrator'))->toBe([]);
});

/**
 * @return list<string>
 */
function consumerLaravelRoots(): array
{
    $workspaceRoot = discoverWorkspaceRoot();

    if ($workspaceRoot === null) {
        test()->markTestSkipped('Workspace root with both demo/laravel and tests/laravel is not mounted in this environment.');
    }

    return [
        $workspaceRoot.'/demo/laravel',
        $workspaceRoot.'/tests/laravel',
    ];
}

/**
 * @return array{exitCode:int,report:array<string,mixed>}
 */
function analyseConsumerPhpStan(string $root): array
{
    $phpstan = $root.'/vendor/bin/phpstan';

    if (! is_file($phpstan)) {
        test()->markTestSkipped(sprintf('phpstan binary is not available in [%s].', $root));
    }

    $command = sprintf(
        'cd %s && %s %s analyse --error-format=json --no-progress --memory-limit=1G -c %s %s 2>&1',
        escapeshellarg($root),
        escapeshellarg(PHP_BINARY),
        escapeshellarg($phpstan),
        escapeshellarg($root.'/phpstan.neon'),
        escapeshellarg($root.'/app'),
    );

    $output = [];
    $exitCode = 0;
    exec($command, $output, $exitCode);

    $report = json_decode(implode("\n", $output), true);

    if (! is_array($report)) {
        throw new RuntimeException('phpstan did not emit JSON output: '.implode("\n", $output));
    }

    return [
        'exitCode' => $exitCode,
        'report' => $report,
    ];
}

/**
 * @param  array<string, mixed>  $report
 * @return list<string>
 */
function consumerRuleMessages(array $report): array
{
    $messages = [];

    foreach (($report['files'] ?? []) as $file) {
        if (! is_array($file)) {
            continue;
        }

        foreach (($file['messages'] ?? []) as $message) {
            if (is_array($message) && isset($message['message']) && is_string($message['message'])) {
                $messages[] = $message['message'];
            }
        }
    }

    return $messages;
}

/**
 * @return list<string>
 */
function activeCodeReferences(string $needle): array
{
    $workspaceRoot = discoverWorkspaceRoot();

    if ($workspaceRoot === null) {
        test()->markTestSkipped('Workspace root with both Laravel consumers is not mounted in this environment.');
    }

    $packageRoot = realpath($workspaceRoot.'/tests/laravel/vendor/init/photon');

    if (! is_string($packageRoot) || $packageRoot === '') {
        test()->markTestSkipped('init/photon package mirror is not available in tests/laravel/vendor.');
    }

    $roots = [
        $workspaceRoot.'/demo/laravel/app',
        $workspaceRoot.'/tests/laravel/app',
        $packageRoot.'/src',
    ];

    $matches = [];

    foreach ($roots as $root) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
        );

        foreach ($iterator as $fileInfo) {
            if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
                continue;
            }

            $contents = file_get_contents($fileInfo->getPathname());

            if (! is_string($contents) || ! str_contains($contents, $needle)) {
                continue;
            }

            $matches[] = $fileInfo->getPathname();
        }
    }

    sort($matches);

    return $matches;
}

function discoverWorkspaceRoot(): ?string
{
    $testsLaravelRoot = realpath(__DIR__.'/../../..');

    if (! is_string($testsLaravelRoot) || $testsLaravelRoot === '') {
        return null;
    }

    $candidates = [
        realpath($testsLaravelRoot.'/../..'),
        realpath('/workspace-root'),
        realpath('/home/user/ws/apps/photon'),
    ];

    foreach ($candidates as $candidate) {
        if (
            is_string($candidate)
            && is_dir($candidate.'/demo/laravel')
            && is_dir($candidate.'/tests/laravel')
        ) {
            return $candidate;
        }
    }

    return null;
}
