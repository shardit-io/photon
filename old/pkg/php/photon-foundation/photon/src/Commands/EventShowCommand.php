<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Init\Photon\Commands\Concerns\InteractsWithStructuredConsoleOutput;
use Init\Photon\VersionedState\Audit\ComplianceExportConsoleAccess;
use Init\Photon\VersionedState\Audit\AuditQuery;
use Init\Photon\VersionedState\EventStreamLogger;
use Init\Photon\VersionedState\Inspection\InspectionNormalizer;

final class EventShowCommand extends Command
{
    use InteractsWithStructuredConsoleOutput;

    protected $signature = 'photon:event:show
        {eventId : Event identifier to inspect.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Show one Photon event with direct causation links and the full correlation tree.';

    public function handle(
        ComplianceExportConsoleAccess $access,
        AuditQuery $audit,
        InspectionNormalizer $normalizer,
        EventStreamLogger $logger,
    ): int {
        $eventId = trim((string) $this->argument('eventId'));
        $json = (bool) $this->option('json');

        if (! $access->canExport()) {
            return $this->renderStructuredFailure('Photon inspection is denied in console context.', $json);
        }

        try {
            $inspection = $audit->inspect($eventId);
        } catch (ModelNotFoundException) {
            return $this->renderStructuredFailure(sprintf(
                'Unknown event [%s].',
                $eventId,
            ), $json);
        } catch (\Throwable $exception) {
            return $this->renderStructuredFailure($exception->getMessage(), $json);
        }

        $selected = $normalizer->auditEntry($inspection['selected']);
        $parent = $inspection['parent'] === null ? null : $normalizer->auditEntry($inspection['parent']);
        $children = array_map(
            fn ($entry): array => $normalizer->auditEntry($entry),
            $inspection['children'],
        );
        $correlation = [
            'id' => $inspection['correlation']['id'],
            'selected' => $inspection['correlation']['selected'] === null
                ? null
                : $normalizer->auditEntry($inspection['correlation']['selected']),
            'count' => $inspection['correlation']['count'],
            'roots' => array_map(
                fn (array $node): array => $normalizer->correlationNode($node),
                $inspection['correlation']['roots'],
            ),
        ];

        $payload = [
            'selected' => $selected,
            'parent' => $parent,
            'parent_missing' => $inspection['parent_missing'],
            'children' => $children,
            'correlation' => $correlation,
        ];

        $correlationEvents = $inspection['correlation']['id'] === null
            ? [$selected]
            : array_map(
                fn ($entry): array => $normalizer->auditEntry($entry),
                $inspection['correlation']['events'],
            );

        return $this->renderStructuredSuccess($payload, $json, function () use ($selected, $parent, $children, $logger, $correlationEvents, $inspection): void {
            $this->info(sprintf(
                '%s#%s',
                $selected['event_type'],
                $selected['event_id'],
            ));
            $this->line(sprintf(
                'Aggregate: %s:%s @ version %d',
                $selected['aggregate_type'],
                $selected['aggregate_id'],
                $selected['aggregate_version'],
            ));
            $this->line(sprintf('Schema version: %d', $selected['schema_version']));
            $this->line(sprintf('Recorded at: %s', $selected['recorded_at'] ?? 'unknown'));
            $this->line(sprintf('Actor: %s', $selected['actor_display']));
            $this->line(sprintf('Correlation: %s', $selected['correlation_id'] ?? 'none'));
            $this->line(sprintf('Command: %s', $selected['command_id'] ?? 'none'));
            $this->line(sprintf('Causation: %s', $selected['causation_id'] ?? 'none'));

            if (($selected['payload'] ?? []) !== []) {
                $this->line('Payload:');
                $this->line($this->prettyJson($selected['payload']));
            }

            if ($parent !== null) {
                $this->line(sprintf('Parent: %s#%s', $parent['event_type'], $parent['event_id']));
            } elseif ($inspection['parent_missing']) {
                $this->line(sprintf('Parent: missing [%s]', $selected['causation_id'] ?? 'unknown'));
            } else {
                $this->line('Parent: none');
            }

            if ($children === []) {
                $this->line('Children: none');
            } else {
                $this->line('Children:');

                foreach ($children as $child) {
                    $this->line(sprintf(
                        '  - %s#%s',
                        $child['event_type'],
                        $child['event_id'],
                    ));
                }
            }

            $this->line('Causation tree:');
            $this->line($logger->render($correlationEvents));
        });
    }
}
