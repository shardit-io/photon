<?php

declare(strict_types=1);

namespace Tests\Feature\VersionedState;

use PHPUnit\Framework\TestCase;
use RuntimeException;

final class NoDirectWritesAnywhereRuleTest extends TestCase
{
    public function test_allows_projector_owned_direct_writes_under_the_shared_direct_write_rule(): void
    {
        $result = $this->analyseDirectWriteFixtures(
            [
                $this->directWriteFixturePath('NoDirectWrites/FixtureModel.php'),
                $this->directWriteFixturePath('NoDirectWritesAnywhere/AllowedProjector.php'),
            ],
            $this->packagePhpStanConfigPath(),
        );

        self::assertSame(0, $result['exitCode']);
        self::assertSame([], $this->ruleMessagesFromReport($result['report']));
    }

    public function test_reports_direct_writes_outside_projector_owned_boundaries(): void
    {
        $result = $this->analyseDirectWriteFixtures(
            [
                $this->directWriteFixturePath('NoDirectWrites/FixtureModel.php'),
                $this->directWriteFixturePath('NoDirectWritesAnywhere/BadService.php'),
            ],
            $this->packagePhpStanConfigPath(),
        );

        $messages = $this->ruleMessagesFromReport($result['report']);

        self::assertNotSame(0, $result['exitCode']);
        self::assertTrue($this->containsRuleMessage($messages, 'BadService::persist()'));
        self::assertTrue($this->containsRuleMessage($messages, '[save()]'));
        self::assertTrue($this->containsRuleMessage($messages, '[update()]'));
        self::assertTrue($this->containsRuleMessage($messages, '[create()]'));
    }

    public function test_reports_filament_direct_writes_exactly_once_under_the_canonical_package_import(): void
    {
        $result = $this->analyseDirectWriteFixtures(
            [
                $this->directWriteFixturePath('NoDirectWrites/FixtureModel.php'),
                $this->directWriteFixturePath('NoDirectWritesInFilament/BadFilamentPage.php'),
            ],
            $this->packagePhpStanConfigPath(),
        );

        $messages = $this->ruleMessagesFromReport($result['report']);

        self::assertNotSame(0, $result['exitCode']);
        self::assertCount(1, $messages);
        self::assertTrue($this->containsRuleMessage($messages, 'BadFilamentPage::persist()'));
        self::assertTrue($this->containsRuleMessage($messages, '[save()]'));
    }

    /**
     * @param  list<string>  $fixtures
     * @return array{exitCode:int,report:array<string,mixed>}
     */
    private function analyseDirectWriteFixtures(array $fixtures, string $configPath): array
    {
        $packageRoot = dirname(__DIR__, 3);
        $phpstan = $this->resolvePhpStanBinaryForDirectWriteTests();

        $command = sprintf(
            'cd %s && %s %s analyse --error-format=json --no-progress --memory-limit=1G -c %s %s 2>&1',
            escapeshellarg($packageRoot),
            escapeshellarg(PHP_BINARY),
            escapeshellarg($phpstan),
            escapeshellarg($configPath),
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

    private function resolvePhpStanBinaryForDirectWriteTests(): string
    {
        $packageRoot = dirname(__DIR__, 3);
        $candidates = [
            getenv('PHOTON_PHPSTAN_BIN') ?: null,
            $packageRoot.'/vendor/bin/phpstan',
            $packageRoot.'/vendor/bin/phpstan.phar',
            '/var/www/vendor/bin/phpstan',
            '/var/www/vendor/bin/phpstan.phar',
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && is_file($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException(sprintf(
            'PhpStan binary is required for %s. Checked: %s',
            __CLASS__,
            implode(', ', array_filter($candidates, static fn (?string $candidate): bool => is_string($candidate) && $candidate !== '')),
        ));
    }

    private function packagePhpStanConfigPath(): string
    {
        return dirname(__DIR__, 3).'/phpstan.neon';
    }

    private function directWriteFixturePath(string $path): string
    {
        return dirname(__DIR__, 2).'/Fixtures/PhpStan/'.$path;
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<string>
     */
    private function ruleMessagesFromReport(array $report): array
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
    private function containsRuleMessage(array $messages, string $needle): bool
    {
        foreach ($messages as $message) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }
}
