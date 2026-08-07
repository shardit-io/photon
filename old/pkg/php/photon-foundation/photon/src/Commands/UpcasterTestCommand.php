<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Init\Photon\Commands\Concerns\InteractsWithStructuredConsoleOutput;
use Init\Photon\VersionedState\Testing\UpcasterFixtures\UpcasterFixtureRunner;
use Init\Photon\VersionedState\Testing\UpcasterFixtures\UpcasterFixtureResult;

final class UpcasterTestCommand extends Command
{
    use InteractsWithStructuredConsoleOutput;

    protected $signature = 'photon:upcaster:test
        {--fixture=* : Limit execution to one or more registered fixture names.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Execute registered Photon upcaster fixtures.';

    public function handle(UpcasterFixtureRunner $runner): int
    {
        $fixtures = array_values(array_filter(
            array_map(
                static fn (mixed $fixture): string => trim((string) $fixture),
                (array) $this->option('fixture'),
            ),
            static fn (string $fixture): bool => $fixture !== '',
        ));
        $json = (bool) $this->option('json');

        try {
            $results = $runner->run($fixtures);
        } catch (\Throwable $exception) {
            return $this->renderStructuredFailure($exception->getMessage(), $json);
        }

        $summary = [
            'passed' => count(array_filter($results, fn (UpcasterFixtureResult $result): bool => $result->status === 'passed')),
            'skipped' => count(array_filter($results, fn (UpcasterFixtureResult $result): bool => $result->status === 'skipped')),
            'failed' => count(array_filter($results, fn (UpcasterFixtureResult $result): bool => $result->status === 'failed')),
        ];
        $payload = [
            'summary' => $summary,
            'results' => array_map(
                fn (UpcasterFixtureResult $result): array => $result->toArray(),
                $results,
            ),
        ];
        $exitCode = $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;

        return $this->renderStructuredSuccess($payload, $json, function () use ($payload): void {
            foreach ($payload['results'] as $result) {
                $line = sprintf(
                    '[%s] %s (%s %d→%d)',
                    strtoupper((string) $result['status']),
                    $result['fixture'],
                    $result['event_type'],
                    $result['from_version'],
                    $result['to_version'],
                );

                if (is_string($result['detail']) && $result['detail'] !== '') {
                    $line .= ' '.$result['detail'];
                }

                $this->line($line);
            }

            $this->line(sprintf(
                'Summary: %d passed, %d skipped, %d failed.',
                $payload['summary']['passed'],
                $payload['summary']['skipped'],
                $payload['summary']['failed'],
            ));
        }, $exitCode);
    }
}
