<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Init\Photon\Commands\Concerns\InteractsWithStructuredConsoleOutput;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Rebuild\RebuildRegistry;

final class ReplayValidateSnapshotsCommand extends Command
{
    use InteractsWithStructuredConsoleOutput;

    protected $signature = 'photon:replay:validate-snapshots
        {--type=* : Limit validation to one or more registered projection types.}
        {--limit=100 : Maximum subjects per rebuild definition.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Compare snapshot-based hydration with full replay for registered rebuild definitions.';

    public function handle(
        RebuildRegistry $registry,
        OperationalGuards $operationalGuards,
    ): int {
        $json = (bool) $this->option('json');
        $limit = (int) $this->option('limit');

        if ($limit < 1) {
            return $this->renderInvalidLimitPayload($limit, $json);
        }

        $requestedTypes = array_values(array_filter(array_map(
            static fn (mixed $value): string => trim((string) $value),
            (array) $this->option('type'),
        )));
        $definitionsByType = [];

        foreach ($registry->all() as $definition) {
            $definitionsByType[$definition->type()] = $definition;
        }

        if ($requestedTypes !== []) {
            $unknownTypes = array_values(array_diff($requestedTypes, array_keys($definitionsByType)));

            if ($unknownTypes !== []) {
                return $this->renderUnknownTypesPayload($unknownTypes, $limit, $json);
            }
        }

        $selectedDefinitions = $requestedTypes === []
            ? array_values($definitionsByType)
            : array_map(
                static fn (string $type) => $definitionsByType[$type],
                $requestedTypes,
            );
        $checkedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $definitions = [];
        $violations = [];
        $errors = [];
        $totalMismatches = 0;
        $checkedDefinitions = 0;

        foreach ($selectedDefinitions as $definition) {
            $checkedDefinitions++;

            try {
                $mismatches = $definition->validateSnapshots($limit);
                $totalMismatches += count($mismatches);
                $definitions[] = [
                    'type' => $definition->type(),
                    'invalid' => count($mismatches),
                ];
                $rows = [];

                foreach ($mismatches as $mismatch) {
                    $details = $this->sanitizeDetails($mismatch->details);
                    $rows[] = [
                        'id' => (string) Str::uuid7(),
                        'projection_type' => $definition->type(),
                        'subject_type' => $mismatch->subjectType,
                        'subject_id' => $mismatch->subjectId,
                        'snapshot_hash' => $mismatch->snapshotHash,
                        'replay_hash' => $mismatch->replayHash,
                        'details' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                        'checked_at' => $checkedAt->format('Y-m-d H:i:s.u'),
                    ];

                    $violations[] = [
                        'projection_type' => $definition->type(),
                        'subject_type' => $mismatch->subjectType,
                        'subject_id' => $mismatch->subjectId,
                        'snapshot_hash' => $mismatch->snapshotHash,
                        'replay_hash' => $mismatch->replayHash,
                        'details' => $details,
                    ];
                }

                $operationalGuards->refreshSnapshotMismatches($definition->type(), $rows);
            } catch (\Throwable $exception) {
                $this->logRedactedFailure(
                    'snapshot_validation_failed',
                    [
                        'command' => 'photon:replay:validate-snapshots',
                        'projection_type' => $definition->type(),
                    ],
                    $exception,
                );
                $errors[] = [
                    'projection_type' => $definition->type(),
                    'code' => 'snapshot_validation_failed',
                    'message' => 'Snapshot validation failed.',
                ];
            }
        }

        return $this->renderStructuredSuccess(
            [
                'command' => 'photon:replay:validate-snapshots',
                'checked_at' => $checkedAt->format(DATE_ATOM),
                'limit' => $limit,
                'summary' => [
                    'checked' => $checkedDefinitions,
                    'invalid' => $totalMismatches,
                ],
                'violations' => $violations,
                'definitions' => $definitions,
                'errors' => $errors,
            ],
            $json,
            function () use ($checkedDefinitions, $errors, $totalMismatches): void {
                $this->info(sprintf(
                    'Snapshot validation finished: checked=%d invalid=%d errors=%d',
                    $checkedDefinitions,
                    $totalMismatches,
                    count($errors),
                ));

                if ($errors !== []) {
                    $this->error('Snapshot validation failed for one or more projection types.');
                }
            },
            $totalMismatches === 0 && $errors === [] ? self::SUCCESS : self::FAILURE,
        );
    }

    private function renderInvalidLimitPayload(int $limit, bool $json): int
    {
        $payload = [
            'command' => 'photon:replay:validate-snapshots',
            'limit' => $limit,
            'summary' => [
                'checked' => 0,
                'invalid' => 0,
            ],
            'violations' => [],
            'definitions' => [],
            'errors' => [[
                'code' => 'invalid_limit',
                'message' => 'The --limit option must be a positive integer.',
            ]],
        ];

        return $this->renderStructuredSuccess(
            $payload,
            $json,
            function (): void {
                $this->error('The --limit option must be a positive integer.');
            },
            self::FAILURE,
        );
    }

    /**
     * @param  list<string>  $unknownTypes
     */
    private function renderUnknownTypesPayload(array $unknownTypes, int $limit, bool $json): int
    {
        $payload = [
            'command' => 'photon:replay:validate-snapshots',
            'limit' => $limit,
            'summary' => [
                'checked' => 0,
                'invalid' => 0,
            ],
            'violations' => [],
            'definitions' => [],
            'errors' => [[
                'code' => 'unknown_projection_type',
                'message' => 'One or more requested projection types are not registered.',
                'types' => $unknownTypes,
            ]],
        ];

        return $this->renderStructuredSuccess(
            $payload,
            $json,
            function () use ($unknownTypes): void {
                $this->error(sprintf(
                    'Unknown projection type(s): %s',
                    implode(', ', $unknownTypes),
                ));
            },
            self::FAILURE,
        );
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function sanitizeDetails(array $details): array
    {
        if ($details === []) {
            return [];
        }

        return [
            'redacted' => true,
            'entry_count' => $this->countDetailEntries($details),
        ];
    }

    private function countDetailEntries(mixed $value): int
    {
        if (is_array($value)) {
            return array_sum(array_map(
                fn (mixed $item): int => $this->countDetailEntries($item),
                $value,
            ));
        }

        return 1;
    }
}
