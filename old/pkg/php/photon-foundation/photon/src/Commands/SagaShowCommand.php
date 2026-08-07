<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Init\Photon\Commands\Concerns\InteractsWithStructuredConsoleOutput;
use Init\Photon\VersionedState\Audit\ComplianceExportConsoleAccess;
use Init\Photon\VersionedState\Audit\AuditQuery;
use Init\Photon\VersionedState\EventStreamLogger;
use Init\Photon\VersionedState\Inspection\InspectionNormalizer;
use Init\Photon\VersionedState\Sagas\SagaInspectionQuery;

final class SagaShowCommand extends Command
{
    use InteractsWithStructuredConsoleOutput;

    protected $signature = 'photon:saga:show
        {sagaKey : Persisted saga key in the form <event-id>::<workflow-class>.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Show one persisted Photon saga state and its start-event context.';

    public function handle(
        ComplianceExportConsoleAccess $access,
        SagaInspectionQuery $sagas,
        InspectionNormalizer $normalizer,
        AuditQuery $audit,
        EventStreamLogger $logger,
    ): int {
        $sagaKey = trim((string) $this->argument('sagaKey'));
        $json = (bool) $this->option('json');

        if (! $access->canExport()) {
            return $this->renderStructuredFailure('Photon inspection is denied in console context.', $json);
        }

        try {
            $record = $sagas->find($sagaKey);
        } catch (\InvalidArgumentException $exception) {
            return $this->renderStructuredFailure($exception->getMessage(), $json);
        } catch (\Throwable $exception) {
            return $this->renderStructuredFailure($exception->getMessage(), $json);
        }

        if ($record === null) {
            return $this->renderStructuredFailure(sprintf(
                'Unknown saga [%s].',
                $sagaKey,
            ), $json);
        }

        $payload = $normalizer->sagaRecord($record);
        $requestEvents = [];

        if ($record->startEvent?->correlation_id !== null) {
            $requestEvents = array_map(
                fn ($entry): array => $normalizer->auditEntry($entry),
                $audit->inspectCorrelation($record->startEvent->correlation_id)['events'],
            );
            $payload['correlation'] = [
                'id' => $record->startEvent->correlation_id,
                'count' => count($requestEvents),
            ];
        } else {
            $payload['correlation'] = null;
        }

        return $this->renderStructuredSuccess($payload, $json, function () use ($payload, $requestEvents, $logger): void {
            $this->info($payload['saga_key']);
            $this->line(sprintf(
                'Workflow: %s',
                $payload['workflow_class'],
            ));
            $this->line(sprintf(
                'Status: %s (retries: %d)',
                $payload['status'],
                $payload['retry_count'],
            ));
            $this->line(sprintf(
                'Aggregate: %s:%s @ version %d',
                $payload['aggregate_type'],
                $payload['aggregate_id'],
                $payload['aggregate_version'],
            ));
            $this->line(sprintf(
                'Start event: %s#%s',
                $payload['event_type'],
                $payload['event_id'],
            ));
            $this->line(sprintf(
                'Temporal workflow: %s',
                $payload['started_workflow_id'] ?? 'not started',
            ));

            if ($payload['started_run_id'] !== null) {
                $this->line(sprintf('Run ID: %s', $payload['started_run_id']));
            }

            if ($payload['task_queue'] !== null) {
                $this->line(sprintf('Task queue: %s', $payload['task_queue']));
            }

            if ($payload['failure_message'] !== null) {
                $this->line(sprintf('Failure: %s', $payload['failure_message']));
            }

            if ($payload['temporal_web_url'] !== null) {
                $this->line(sprintf('Temporal web: %s', $payload['temporal_web_url']));
            }

            if ($payload['start_event_missing']) {
                $this->line('Start event: missing from the audit store.');
            } elseif ($requestEvents !== []) {
                $this->line(sprintf('Correlation: %s', $payload['correlation']['id']));
                $this->line('Request events:');
                $this->line($logger->render($requestEvents));
            }
        });
    }
}
