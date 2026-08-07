<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan;

use Init\Photon\PhpStan\Rules\ActivityDispatchContextRule;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use RuntimeException;
use Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures\BadActivity;

/**
 * Executable PHPStan-side coverage for the opt-in
 * ActivityDispatchContextRule advisory.
 *
 * @extends RuleTestCase<ActivityDispatchContextRule>
 */
final class ActivityDispatchContextRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new ActivityDispatchContextRule;
    }

    public function test_helper_based_photon_activity_stays_clean(): void
    {
        $this->analyse(
            [__DIR__.'/Fixtures/GoodActivity.php'],
            [],
        );
    }

    public function test_direct_bypasses_inside_photon_activity_are_reported(): void
    {
        $this->analyse(
            [__DIR__.'/Fixtures/BadActivity.php'],
            [
                [
                    sprintf(
                        '%s::dispatchDirectly() calls %s::dispatch() directly without going through %s — '
                        .'use $this->dispatch(...) so correlation_id / command_id propagate.',
                        BadActivity::class,
                        CommandBus::class,
                        WorkflowContext::class,
                    ),
                    26,
                    sprintf(
                        'Replace direct %s::dispatch() with $this->dispatch(...) inside PhotonActivity subclasses.',
                        CommandBus::class,
                    ),
                ],
                [
                    sprintf(
                        '%s::appendDirectly() calls %s::append() directly without going through %s — '
                        .'use $this->recordEvent(...) so correlation_id / command_id propagate.',
                        BadActivity::class,
                        EventStore::class,
                        WorkflowContext::class,
                    ),
                    31,
                    sprintf(
                        'Replace direct %s::append() with $this->recordEvent(...) inside PhotonActivity subclasses.',
                        EventStore::class,
                    ),
                ],
            ],
        );
    }

    public function test_non_photon_activity_scopes_stay_out_of_scope(): void
    {
        $this->analyse(
            [__DIR__.'/Fixtures/NonActivityController.php'],
            [],
        );
    }

    public function test_canonical_package_import_leaves_the_advisory_disabled_by_default(): void
    {
        $result = $this->analyseThroughConsumerPhpStan(
            [
                __DIR__.'/Fixtures/GoodActivity.php',
                __DIR__.'/Fixtures/BadActivity.php',
                __DIR__.'/Fixtures/NonActivityController.php',
            ],
            registerActivityDispatchRule: false,
        );

        self::assertNotSame(0, $result['exitCode']);
        self::assertTrue($this->reportContainsIdentifier($result['report'], 'photon.activityReplayAssertionMissing'));
        self::assertSame([], $this->ruleMessages($result['report']));
    }

    public function test_explicit_consumer_rule_registration_enables_the_advisory(): void
    {
        $result = $this->analyseThroughConsumerPhpStan(
            [
                __DIR__.'/Fixtures/GoodActivity.php',
                __DIR__.'/Fixtures/BadActivity.php',
                __DIR__.'/Fixtures/NonActivityController.php',
            ],
            registerActivityDispatchRule: true,
        );

        $messages = $this->ruleMessages($result['report']);

        self::assertNotSame(0, $result['exitCode']);
        self::assertCount(2, $messages);
        self::assertTrue($this->containsMessage($messages, 'BadActivity::dispatchDirectly() calls'));
        self::assertTrue($this->containsMessage($messages, 'BadActivity::appendDirectly() calls'));
        self::assertFalse($this->containsMessage($messages, 'GoodActivity'));
        self::assertFalse($this->containsMessage($messages, 'NonActivityController'));
    }

    /**
     * @param  list<string>  $fixtures
     * @return array{exitCode:int,report:array<string,mixed>}
     */
    private function analyseThroughConsumerPhpStan(array $fixtures, bool $registerActivityDispatchRule): array
    {
        $laravelRoot = $this->laravelRoot();
        $phpstan = $laravelRoot.'/vendor/bin/phpstan';

        if (! is_file($phpstan)) {
            self::markTestSkipped(sprintf('phpstan binary is not available in [%s].', $laravelRoot));
        }

        $configPath = $this->writeConsumerPhpStanConfig($registerActivityDispatchRule);

        try {
            $command = sprintf(
                'cd %s && %s %s analyse --error-format=json --no-progress --memory-limit=1G -c %s %s 2>&1',
                escapeshellarg($laravelRoot),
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
        } finally {
            @unlink($configPath);
        }
    }

    private function writeConsumerPhpStanConfig(bool $registerActivityDispatchRule): string
    {
        $laravelRoot = $this->laravelRoot();
        $tmpDir = sys_get_temp_dir().'/photon-activity-dispatch-'.($registerActivityDispatchRule ? 'opt-in' : 'default');
        $services = $registerActivityDispatchRule
            ? "\nservices:\n    -\n        class: Init\\Photon\\PhpStan\\Rules\\ActivityDispatchContextRule\n        tags:\n            - phpstan.rules.rule\n"
            : "\n";

        $basePath = tempnam($laravelRoot, 'activity-dispatch-phpstan-');

        if (! is_string($basePath) || $basePath === '') {
            throw new RuntimeException('Failed to create a temporary phpstan config file.');
        }

        $configPath = $basePath.'.neon';

        if (! @rename($basePath, $configPath)) {
            @unlink($basePath);

            throw new RuntimeException('Failed to finalize the temporary phpstan config path.');
        }

        $contents = <<<NEON
includes:
    - vendor/init/photon/phpstan.neon
{$services}parameters:
    level: 5
    tmpDir: {$tmpDir}

NEON;

        if (file_put_contents($configPath, $contents) === false) {
            @unlink($configPath);

            throw new RuntimeException('Failed to write the temporary phpstan config file.');
        }

        return $configPath;
    }

    private function laravelRoot(): string
    {
        return dirname(__DIR__, 6);
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<string>
     */
    private function ruleMessages(array $report): array
    {
        $messages = [];

        foreach (($report['files'] ?? []) as $file) {
            if (! is_array($file)) {
                continue;
            }

            foreach (($file['messages'] ?? []) as $message) {
                if (
                    is_array($message)
                    && ($message['identifier'] ?? null) === 'photon.activityDispatchContext'
                    && isset($message['message'])
                    && is_string($message['message'])
                ) {
                    $messages[] = $message['message'];
                }
            }
        }

        return $messages;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function reportContainsIdentifier(array $report, string $identifier): bool
    {
        foreach (($report['files'] ?? []) as $file) {
            if (! is_array($file)) {
                continue;
            }

            foreach (($file['messages'] ?? []) as $message) {
                if (is_array($message) && ($message['identifier'] ?? null) === $identifier) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $messages
     */
    private function containsMessage(array $messages, string $needle): bool
    {
        foreach ($messages as $message) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }
}
