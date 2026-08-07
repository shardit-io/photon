<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Console;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\Profile\Console\Support\LegacyProfileStructuredJsonDecoder;
use Init\Photon\Profile\Events\ProfileAuditImported;
use Init\Photon\Profile\Rebuild\ProfileProjectionRebuildDefinition;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Migration\LegacyImportAppend;
use Init\Photon\VersionedState\Migration\LegacyImportDefinition;
use Init\Photon\VersionedState\Migration\LegacyImporter;
use Init\Photon\VersionedState\Migration\LegacyImportIdentity;
use Init\Photon\VersionedState\Migration\LegacyImportSource;
use Init\Photon\VersionedState\Migration\LegacyRecordIdentity;

final class ProfileImportLegacyAuditsCommand extends LegacyImporter
{
    protected $signature = 'profile:import-legacy:audits
        {--after-recorded-at= : Internal resume watermark for audit-and-swap convergence loops.}
        {--after-id= : Internal resume watermark for audit-and-swap convergence loops.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Internal runtime for importing legacy profile audits into versioned-state events.';

    protected $hidden = true;

    /**
     * @var array{recordedAt:string,id:string}|null
     */
    private ?array $runtimeResumeFrom = null;

    /**
     * @var array{recordedAt:string,id:string}|null
     */
    private ?array $runtimeWatermark = null;

    /**
     * @var array<string, true>
     */
    private array $importedAuditIds = [];

    protected function beforeHandleImport(
        EventStore $events,
        LegacyImportIdentity $identity,
        CausationContext $causation,
    ): ?int {
        if (($failure = $this->assertLegacyImportAllowed()) !== null) {
            return $failure;
        }

        $this->runtimeResumeFrom = $this->resolvedResumeWatermark();
        $this->runtimeWatermark = $this->runtimeResumeFrom;
        $this->importedAuditIds = [];

        return null;
    }

    protected function definition(): LegacyImportDefinition
    {
        $query = DB::query()
            ->from('photon_profile_audits as audits')
            ->leftJoin('photon_profiles as profiles', 'profiles.id', '=', 'audits.profile_id')
            ->select([
                'audits.id as legacy_audit_id',
                'audits.profile_id',
                'audits.event',
                'audits.actor',
                'audits.payload',
                'audits.created_at',
                'profiles.id as joined_profile_id',
            ]);

        $this->applyResumeFilter($query, 'audits.created_at', 'audits.id');

        return LegacyImportDefinition::make('profile.legacy_audit_import')
            ->source(LegacyImportSource::eloquent(
                'profile_audits',
                $query
                    ->orderBy('audits.created_at')
                    ->orderBy('audits.id'),
            ))
            ->batchSize(250)
            ->progressEvery(50);
    }

    protected function importActor(): string
    {
        return 'migration:profile-audits';
    }

    protected function failFastSourceValidation(): bool
    {
        return true;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function validateSourceRow(array $row): void
    {
        $legacyAuditId = $this->requiredString(
            $row['legacy_audit_id'] ?? null,
            'Legacy profile audit id is required.',
        );
        $recordedAt = $this->normalizeTimestamp($row['created_at'] ?? null);
        $this->rememberWatermark($row['created_at'] ?? null, $legacyAuditId, $recordedAt);
        $profileId = $this->requiredString(
            $row['profile_id'] ?? null,
            sprintf(
                'Legacy profile audit [%s] is malformed: profile_id is required for migration.',
                $legacyAuditId,
            ),
        );

        if (! is_scalar($row['joined_profile_id'] ?? null) || trim((string) $row['joined_profile_id']) === '') {
            throw new \LogicException(sprintf(
                'Legacy profile audit [%s] references missing profile [%s].',
                $legacyAuditId,
                $profileId,
            ));
        }

        $this->requiredString(
            $row['event'] ?? null,
            sprintf(
                'Legacy profile audit [%s] is malformed: event is required for migration.',
                $legacyAuditId,
            ),
        );

        LegacyProfileStructuredJsonDecoder::assertFieldsDecodeToArrays(
            'audit',
            $legacyAuditId,
            [
                'actor' => $row['actor'] ?? null,
                'payload' => $row['payload'] ?? null,
            ],
        );
    }

    /**
     * @param  list<array<string, mixed>>  $batch
     */
    protected function beforeBatch(array $batch): void
    {
        $legacyAuditIds = array_values(array_unique(array_map(
            fn (array $row): string => $this->requiredString(
                $row['legacy_audit_id'] ?? null,
                'Legacy profile audit id is required.',
            ),
            $batch,
        )));

        if ($legacyAuditIds === []) {
            $this->importedAuditIds = [];

            return;
        }

        $eventIds = array_map(
            fn (string $legacyAuditId): string => $this->eventIdFor(
                new LegacyRecordIdentity('profile_audits', $legacyAuditId),
            ),
            $legacyAuditIds,
        );
        $persistedEventIds = DB::table(EventStore::TABLE)
            ->whereIn('event_id', $eventIds)
            ->pluck('event_id')
            ->map(static fn (mixed $value): string => (string) $value)
            ->all();
        $persistedEventIds = array_flip($persistedEventIds);
        $this->importedAuditIds = [];

        foreach ($legacyAuditIds as $legacyAuditId) {
            $eventId = $this->eventIdFor(new LegacyRecordIdentity('profile_audits', $legacyAuditId));

            if (isset($persistedEventIds[$eventId])) {
                $this->importedAuditIds[$legacyAuditId] = true;
            }
        }
    }

    protected function skipRow(array $row): ?LegacyRecordIdentity
    {
        $legacyAuditId = $this->requiredString(
            $row['legacy_audit_id'] ?? null,
            'Legacy profile audit id is required.',
        );
        $recordedAt = $this->normalizeTimestamp($row['created_at'] ?? null);
        $this->rememberWatermark($row['created_at'] ?? null, $legacyAuditId, $recordedAt);

        if (! isset($this->importedAuditIds[$legacyAuditId])) {
            return null;
        }

        return new LegacyRecordIdentity('profile_audits', $legacyAuditId);
    }

    protected function mapRow(array $row): LegacyImportAppend
    {
        $legacyAuditId = $this->requiredString(
            $row['legacy_audit_id'] ?? null,
            'Legacy profile audit id is required.',
        );
        $profileId = $this->requiredString(
            $row['profile_id'] ?? null,
            sprintf(
                'Legacy profile audit [%s] is malformed: profile_id is required for migration.',
                $legacyAuditId,
            ),
        );

        if (! is_scalar($row['joined_profile_id'] ?? null) || trim((string) $row['joined_profile_id']) === '') {
            throw new \LogicException(sprintf(
                'Legacy profile audit [%s] references missing profile [%s].',
                $legacyAuditId,
                $profileId,
            ));
        }

        $eventName = $this->requiredString(
            $row['event'] ?? null,
            sprintf(
                'Legacy profile audit [%s] is malformed: event is required for migration.',
                $legacyAuditId,
            ),
        );

        $identity = new LegacyRecordIdentity('profile_audits', $legacyAuditId);
        $recordedAt = $this->normalizeTimestamp($row['created_at'] ?? null);
        $this->rememberWatermark($row['created_at'] ?? null, $legacyAuditId, $recordedAt);

        return LegacyImportAppend::forEvent(
            aggregateType: Profile::TYPE,
            aggregateId: $profileId,
            identity: $identity,
            event: new ProfileAuditImported(
                profileId: $profileId,
                legacyAuditId: $legacyAuditId,
                eventName: $eventName,
                actor: LegacyProfileStructuredJsonDecoder::decodeArray(
                    $row['actor'] ?? null,
                    'audit',
                    $legacyAuditId,
                    'actor',
                ),
                payload: LegacyProfileStructuredJsonDecoder::decodeArray(
                    $row['payload'] ?? null,
                    'audit',
                    $legacyAuditId,
                    'payload',
                ),
                eventId: $this->eventIdFor($identity),
                metadata: $this->legacyMetadata($identity),
            ),
            effectiveAt: $recordedAt,
            recordedAt: $recordedAt,
        );
    }

    /**
     * @param  array<string, mixed>  $detail
     * @param  array<string, int>  $counts
     * @return array<string, mixed>
     */
    protected function enrichProgressDetail(array $detail, array $counts): array
    {
        return [
            ...$detail,
            'stage' => 'audits',
            'resumeFrom' => $this->runtimeResumeFrom,
            'watermark' => $this->runtimeWatermark,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function shouldAbortOnRowFailure(array $row, ?LegacyImportAppend $append, \Throwable $exception): bool
    {
        return true;
    }

    /**
     * @return array{recordedAt:string,id:string}|null
     */
    private function resolvedResumeWatermark(): ?array
    {
        $recordedAt = trim((string) ($this->option('after-recorded-at') ?? ''));
        $id = trim((string) ($this->option('after-id') ?? ''));

        if ($recordedAt === '' && $id === '') {
            return null;
        }

        if ($recordedAt === '' || $id === '') {
            throw new \LogicException('The --after-recorded-at and --after-id options must be passed together.');
        }

        return [
            'recordedAt' => $recordedAt,
            'id' => $id,
        ];
    }

    private function applyResumeFilter(QueryBuilder $query, string $recordedAtColumn, string $idColumn): void
    {
        $watermark = $this->runtimeResumeFrom ?? $this->resolvedResumeWatermark();

        if ($watermark === null) {
            return;
        }

        $query->whereRaw(
            sprintf('(%s, %s) > (?, ?)', $recordedAtColumn, $idColumn),
            [$watermark['recordedAt'], $watermark['id']],
        );
    }

    private function rememberWatermark(mixed $rawTimestamp, string $legacyRecordId, DateTimeImmutable $fallback): void
    {
        $recordedAt = is_scalar($rawTimestamp) && trim((string) $rawTimestamp) !== ''
            ? trim((string) $rawTimestamp)
            : $fallback->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');

        $this->runtimeWatermark = [
            'recordedAt' => $recordedAt,
            'id' => $legacyRecordId,
        ];
    }

    private function normalizeTimestamp(mixed $value): DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value->setTimezone(new DateTimeZone('UTC'));
        }

        if ($value instanceof \DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'));
        }

        if (is_string($value) && trim($value) !== '') {
            return new DateTimeImmutable(trim($value), new DateTimeZone('UTC'));
        }

        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private function requiredString(mixed $value, string $message): string
    {
        $normalized = is_scalar($value) ? trim((string) $value) : '';

        if ($normalized === '') {
            throw new \LogicException($message);
        }

        return $normalized;
    }

    private function assertLegacyImportAllowed(): ?int
    {
        $liveTarget = app(ProfileProjectionRebuildDefinition::class)->currentLiveTarget();

        if ($liveTarget === ProfileProjectionRebuildDefinition::SOURCE_TARGET) {
            return null;
        }

        $message = sprintf(
            'Legacy profile import is unavailable because live target [%s] is already active for projection [%s].',
            $liveTarget,
            ProfileProjectionRebuildDefinition::TYPE,
        );

        if ((bool) $this->option('json')) {
            $this->line($this->prettyJson([
                'status' => 'failed',
                'error' => $message,
            ]));

            return self::FAILURE;
        }

        $this->error($message);

        return self::FAILURE;
    }
}
