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

final class CorrelationShowCommand extends Command
{
    use InteractsWithStructuredConsoleOutput;

    protected $signature = 'photon:correlation:show
        {correlationId : Correlation identifier to inspect.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Show all events and persisted sagas for one Photon request correlation.';

    public function handle(
        ComplianceExportConsoleAccess $access,
        AuditQuery $audit,
        SagaInspectionQuery $sagas,
        InspectionNormalizer $normalizer,
        EventStreamLogger $logger,
    ): int {
        $correlationId = trim((string) $this->argument('correlationId'));
        $json = (bool) $this->option('json');

        if (! $access->canExport()) {
            return $this->renderStructuredFailure('Photon inspection is denied in console context.', $json);
        }

        try {
            $correlation = $audit->inspectCorrelation($correlationId);
        } catch (\Throwable $exception) {
            return $this->renderStructuredFailure($exception->getMessage(), $json);
        }

        if ($correlation['count'] === 0) {
            return $this->renderStructuredFailure(sprintf(
                'Unknown correlation [%s].',
                $correlationId,
            ), $json);
        }

        $normalizedEvents = array_map(
            fn ($entry): array => $normalizer->auditEntry($entry),
            $correlation['events'],
        );
        $normalizedSagas = array_map(
            fn ($record): array => $normalizer->sagaRecord($record),
            $sagas->forAuditEntries($correlation['events']),
        );
        $payload = [
            'id' => $correlationId,
            'count' => count($normalizedEvents),
            'events' => $normalizedEvents,
            'roots' => array_map(
                fn (array $node): array => $normalizer->correlationNode($node),
                $correlation['roots'],
            ),
            'sagas' => $normalizedSagas,
        ];

        return $this->renderStructuredSuccess($payload, $json, function () use ($payload, $logger): void {
            $this->info(sprintf('Correlation %s', $payload['id']));
            $this->line(sprintf('Events: %d', $payload['count']));
            $this->line(sprintf('Sagas: %d', count($payload['sagas'])));
            $this->line('Event tree:');
            $this->line($logger->render($payload['events']));

            if ($payload['sagas'] === []) {
                $this->line('Sagas: none');

                return;
            }

            $this->line('Sagas:');

            foreach ($payload['sagas'] as $saga) {
                $this->line(sprintf(
                    '  - %s [%s] from %s#%s',
                    $saga['saga_key'],
                    $saga['status'],
                    $saga['event_type'],
                    $saga['event_id'],
                ));
            }
        });
    }
}
