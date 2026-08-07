<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Init\Photon\Commands\Concerns\InteractsWithStructuredConsoleOutput;
use Init\Photon\VersionedState\Audit\ComplianceExportConsoleAccess;
use Init\Photon\VersionedState\Inspection\AggregateInspector;
use Init\Photon\VersionedState\Inspection\InspectionNormalizer;
use Init\Photon\VersionedState\Inspection\UnsupportedAggregateInspectionException;

final class AggregateShowCommand extends Command
{
    use InteractsWithStructuredConsoleOutput;

    protected $signature = 'photon:aggregate:show
        {aggregateType : Aggregate type registered in Photon.}
        {aggregateId : Aggregate identifier.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Show the current aggregate state and append-ordered event history.';

    public function handle(
        ComplianceExportConsoleAccess $access,
        AggregateInspector $inspector,
        InspectionNormalizer $normalizer,
    ): int {
        $aggregateType = trim((string) $this->argument('aggregateType'));
        $aggregateId = trim((string) $this->argument('aggregateId'));
        $json = (bool) $this->option('json');

        if (! $access->canExport()) {
            return $this->renderStructuredFailure('Photon inspection is denied in console context.', $json);
        }

        try {
            $inspection = $inspector->inspect($aggregateType, $aggregateId);
        } catch (UnsupportedAggregateInspectionException $exception) {
            return $this->renderStructuredFailure($exception->getMessage(), $json);
        } catch (ModelNotFoundException) {
            return $this->renderStructuredFailure(sprintf(
                'Unknown aggregate [%s:%s].',
                $aggregateType,
                $aggregateId,
            ), $json);
        } catch (\Throwable $exception) {
            return $this->renderStructuredFailure($exception->getMessage(), $json);
        }

        $history = array_map(
            fn ($event): array => $normalizer->storedEventEnvelope($event),
            $inspection['history'],
        );
        $payload = [
            'aggregate_type' => $inspection['aggregate_type'],
            'aggregate_id' => $inspection['aggregate_id'],
            'aggregate_class' => $inspection['aggregate_class'],
            'version' => $inspection['version'],
            'state' => $inspection['state'],
            'history' => $history,
        ];

        return $this->renderStructuredSuccess($payload, $json, function () use ($payload): void {
            $this->info(sprintf(
                'Aggregate %s:%s',
                $payload['aggregate_type'],
                $payload['aggregate_id'],
            ));
            $this->line(sprintf('Class: %s', $payload['aggregate_class']));
            $this->line(sprintf('Version: %d', $payload['version']));
            $this->line('State:');
            $this->line($this->prettyJson($payload['state']));
            $this->line('History:');

            foreach ($payload['history'] as $event) {
                $suffix = $event['bumps_aggregate_version'] ? '' : ' [non-bumping]';

                $this->line(sprintf(
                    '  - #%d v%d %s#%s%s',
                    $event['append_order'],
                    $event['aggregate_version'],
                    $event['event_type'],
                    $event['event_id'],
                    $suffix,
                ));
            }
        });
    }
}
