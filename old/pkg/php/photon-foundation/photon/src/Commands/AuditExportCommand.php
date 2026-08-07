<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Init\Photon\VersionedState\Audit\AuditCriteria;
use Init\Photon\VersionedState\Audit\ComplianceExportConsoleAccess;
use Init\Photon\VersionedState\Audit\ComplianceExporter;

final class AuditExportCommand extends Command
{
    protected $signature = 'photon:audit:export
        {--from= : Recorded-at lower bound (YYYY-MM-DD or timestamp).}
        {--to= : Recorded-at upper bound (YYYY-MM-DD or timestamp).}
        {--format= : Export format: csv or json.}';

    protected $description = 'Export Photon audit-log rows for a recorded-at range with PII-safe payload masking.';

    public function handle(
        ComplianceExportConsoleAccess $access,
        ComplianceExporter $exporter,
    ): int {
        if (! $access->canExport()) {
            $this->error('Audit compliance export is denied in console context.');

            return self::FAILURE;
        }

        $fromInput = trim((string) $this->option('from'));
        $toInput = trim((string) $this->option('to'));
        $format = strtolower(trim((string) $this->option('format')));

        if ($fromInput === '' || $toInput === '' || $format === '') {
            $this->error('The --from, --to, and --format options are required.');

            return self::FAILURE;
        }

        try {
            $criteria = new AuditCriteria(
                recordedFrom: $this->parseBound($fromInput, false),
                recordedUntil: $this->parseBound($toInput, true),
            );
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($criteria->recordedFrom > $criteria->recordedUntil) {
            $this->error('The audit export range is invalid: --from must be earlier than or equal to --to.');

            return self::FAILURE;
        }

        try {
            $export = $exporter->export($criteria, $format);
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->output->write($export->contents());

        return self::SUCCESS;
    }

    private function parseBound(string $value, bool $endOfDay): DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $time = $endOfDay ? '23:59:59.999999' : '00:00:00.000000';

            return new DateTimeImmutable(sprintf('%s %s', $value, $time), new DateTimeZone('UTC'));
        }

        try {
            return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'));
        } catch (\Throwable $exception) {
            throw new \InvalidArgumentException(sprintf(
                'Invalid audit export date bound [%s]. Expected YYYY-MM-DD or a parseable timestamp.',
                $value,
            ), previous: $exception);
        }
    }
}
