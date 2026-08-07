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

final class CorrectionChainCommand extends Command
{
    use InteractsWithStructuredConsoleOutput;

    protected $signature = 'photon:correction:chain
        {eventId : Event identifier to inspect.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Show the correction lineage around one Photon event.';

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
            $inspection = $audit->inspectCorrectionChain($eventId);
        } catch (ModelNotFoundException) {
            return $this->renderStructuredFailure(sprintf(
                'Unknown event [%s].',
                $eventId,
            ), $json);
        } catch (\Throwable $exception) {
            return $this->renderStructuredFailure($exception->getMessage(), $json);
        }

        $lineage = array_map(
            fn (array $node): array => $normalizer->correctionLineageNode($node),
            $inspection['lineage'],
        );
        $payload = [
            'selected' => $normalizer->auditEntry($inspection['selected']),
            'anchor' => $inspection['anchor'] === null ? null : $normalizer->auditEntry($inspection['anchor']),
            'lineage' => $lineage,
        ];
        $lineageEvents = array_values(array_map(
            fn (array $node): ?array => ($node['kind'] ?? null) === 'event' ? $node['event'] : null,
            array_filter($lineage, fn (array $node): bool => ($node['kind'] ?? null) === 'event'),
        ));

        return $this->renderStructuredSuccess($payload, $json, function () use ($payload, $lineage, $lineageEvents, $logger): void {
            $this->info(sprintf(
                'Correction chain for %s#%s',
                $payload['selected']['event_type'],
                $payload['selected']['event_id'],
            ));
            $this->line(sprintf(
                'Anchor: %s',
                $payload['anchor'] === null
                    ? 'missing'
                    : $payload['anchor']['event_type'].'#'.$payload['anchor']['event_id'],
            ));
            $this->line('Lineage order:');

            foreach ($lineage as $node) {
                $indent = str_repeat('  ', (int) $node['depth']);

                if (($node['kind'] ?? null) === 'gap') {
                    $this->line(sprintf(
                        '%s- missing target [%s]',
                        $indent,
                        $node['missing_event_id'] ?? 'unknown',
                    ));

                    continue;
                }

                $event = $node['event'];
                $selected = ($node['is_selected'] ?? false) ? ' [selected]' : '';
                $this->line(sprintf(
                    '%s- %s %s#%s%s',
                    $indent,
                    $node['relation'],
                    $event['event_type'],
                    $event['event_id'],
                    $selected,
                ));
            }

            if ($lineageEvents !== []) {
                $this->line('Command/causation view:');
                $this->line($logger->render($lineageEvents));
            }
        });
    }
}
