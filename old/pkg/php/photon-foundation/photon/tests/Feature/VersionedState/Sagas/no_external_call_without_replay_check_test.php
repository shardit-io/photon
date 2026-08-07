<?php

declare(strict_types=1);

it('accepts replay-guarded saga and activity fixtures in phpstan', function (): void {
    $result = analyseNoExternalReplayFixtures([
        fixturePath('GoodSagaWorkflow.php'),
        fixturePath('GoodPhotonActivity.php'),
    ]);

    expect($result['exitCode'])->toBe(0)
        ->and(ruleMessages($result['report']))->toBe([]);
});

it('reports missing replay guards through phpstan for workflows and activities', function (): void {
    $result = analyseNoExternalReplayFixtures([
        fixturePath('BadSagaWorkflow.php'),
        fixturePath('BadPhotonActivity.php'),
    ]);

    $messages = ruleMessages($result['report']);

    expect($result['exitCode'])->not->toBe(0)
        ->and(containsMessage($messages, 'BadSagaWorkflow::run() must short-circuit'))->toBeTrue()
        ->and(containsMessage($messages, 'BadPhotonActivity::charge() must begin with'))->toBeTrue()
        ->and(containsMessage($messages, 'BadPhotonActivity::notify() must begin with'))->toBeTrue();
});

/**
 * @param  list<string>  $fixtures
 * @return array{exitCode:int,report:array<string,mixed>}
 */
function analyseNoExternalReplayFixtures(array $fixtures): array
{
    $packageRoot = dirname(__DIR__, 4);
    $phpstan = resolvePhpStanBinary();

    if ($phpstan === null) {
        test()->markTestSkipped('phpstan binary is not available in this environment.');
    }

    $command = sprintf(
        'cd %s && %s %s analyse --error-format=json --no-progress --memory-limit=1G -c %s %s 2>&1',
        escapeshellarg($packageRoot),
        escapeshellarg(PHP_BINARY),
        escapeshellarg($phpstan),
        escapeshellarg($packageRoot.'/phpstan.neon'),
        implode(' ', array_map(static fn (string $fixture): string => escapeshellarg($fixture), $fixtures)),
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

function resolvePhpStanBinary(): ?string
{
    $packageRoot = dirname(__DIR__, 4);
    $candidates = [
        getenv('PHOTON_PHPSTAN_BIN') ?: null,
        $packageRoot.'/vendor/bin/phpstan',
        '/var/www/vendor/bin/phpstan',
    ];

    foreach ($candidates as $candidate) {
        if (is_string($candidate) && $candidate !== '' && is_file($candidate)) {
            return $candidate;
        }
    }

    return null;
}

function fixturePath(string $fixture): string
{
    return dirname(__DIR__, 3).'/Fixtures/PhpStan/NoExternalCallWithoutReplayCheck/'.$fixture;
}

/**
 * @param  array<string, mixed>  $report
 * @return list<string>
 */
function ruleMessages(array $report): array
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
 * @param  list<string>  $messages
 */
function containsMessage(array $messages, string $needle): bool
{
    foreach ($messages as $message) {
        if (str_contains($message, $needle)) {
            return true;
        }
    }

    return false;
}
