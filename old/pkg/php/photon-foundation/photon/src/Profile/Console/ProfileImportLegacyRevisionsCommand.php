<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Console;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\Profile\Console\Support\LegacyProfileStructuredJsonDecoder;
use Init\Photon\Profile\Events\ProfileSnapshotImported;
use Init\Photon\Profile\Rebuild\ProfileProjectionRebuildDefinition;
use Init\Photon\Profile\Support\ProfileWorkspacePayloadBuilder;
use Init\Photon\Profiles\Support\WebsiteProfileTree;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Migration\LegacyImportAppend;
use Init\Photon\VersionedState\Migration\LegacyImportDefinition;
use Init\Photon\VersionedState\Migration\LegacyImporter;
use Init\Photon\VersionedState\Migration\LegacyImportIdentity;
use Init\Photon\VersionedState\Migration\LegacyImportSource;
use Init\Photon\VersionedState\Migration\LegacyRecordIdentity;

final class ProfileImportLegacyRevisionsCommand extends LegacyImporter
{
    protected $signature = 'profile:import-legacy:revisions
        {--after-recorded-at= : Internal resume watermark for audit-and-swap convergence loops.}
        {--after-id= : Internal resume watermark for audit-and-swap convergence loops.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Internal runtime for importing legacy profile revisions into versioned-state events.';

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
    private array $importedRevisionIds = [];

    public function __construct(
        private readonly ProfileWorkspacePayloadBuilder $payloads,
    ) {
        parent::__construct();
    }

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
        $this->importedRevisionIds = [];

        return null;
    }

    protected function definition(): LegacyImportDefinition
    {
        $query = DB::query()
            ->from('photon_profile_revisions as revisions')
            ->leftJoin('photon_profiles as profiles', 'profiles.id', '=', 'revisions.profile_id')
            ->select([
                'revisions.id as legacy_revision_id',
                'revisions.profile_id',
                'revisions.branch_name',
                'revisions.parents',
                'revisions.message',
                'revisions.actor',
                'revisions.change_summary',
                'revisions.tree_hash',
                'revisions.tree',
                'revisions.created_at',
                'profiles.id as joined_profile_id',
                'profiles.key as profile_key',
                'profiles.name as profile_name',
                'profiles.status as profile_status',
                'profiles.active_branch as profile_active_branch',
                'profiles.main_branch_locked as profile_main_branch_locked',
                'profiles.source as profile_source',
                'profiles.meta as profile_meta',
            ]);

        $this->applyResumeFilter($query, 'revisions.created_at', 'revisions.id');

        return LegacyImportDefinition::make('profile.legacy_revision_import')
            ->source(LegacyImportSource::eloquent(
                'profile_revisions',
                $query
                    ->orderBy('revisions.created_at')
                    ->orderBy('revisions.id'),
            ))
            ->batchSize(250)
            ->progressEvery(50);
    }

    protected function importActor(): string
    {
        return 'migration:profile-revisions';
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
        $legacyRevisionId = $this->requiredString(
            $row['legacy_revision_id'] ?? null,
            'Legacy profile revision id is required.',
        );
        $recordedAt = $this->normalizeTimestamp($row['created_at'] ?? null);
        $this->rememberWatermark($row['created_at'] ?? null, $legacyRevisionId, $recordedAt);
        $profileId = $this->requiredString(
            $row['profile_id'] ?? null,
            sprintf(
                'Legacy profile revision [%s] is malformed: profile_id is required for migration.',
                $legacyRevisionId,
            ),
        );

        if (! is_scalar($row['joined_profile_id'] ?? null) || trim((string) $row['joined_profile_id']) === '') {
            throw new \LogicException(sprintf(
                'Legacy profile revision [%s] references missing profile [%s].',
                $legacyRevisionId,
                $profileId,
            ));
        }

        $this->requiredString(
            $row['branch_name'] ?? null,
            sprintf(
                'Legacy profile revision [%s] is malformed: branch_name is required for migration.',
                $legacyRevisionId,
            ),
        );

        LegacyProfileStructuredJsonDecoder::assertFieldsDecodeToArrays(
            'revision',
            $legacyRevisionId,
            [
                'tree' => $row['tree'] ?? null,
                'profile_source' => $row['profile_source'] ?? null,
                'profile_meta' => $row['profile_meta'] ?? null,
                'parents' => $row['parents'] ?? null,
                'actor' => $row['actor'] ?? null,
                'change_summary' => $row['change_summary'] ?? null,
            ],
        );
    }

    /**
     * @param  list<array<string, mixed>>  $batch
     */
    protected function beforeBatch(array $batch): void
    {
        $legacyRevisionIds = array_values(array_unique(array_map(
            fn (array $row): string => $this->requiredString(
                $row['legacy_revision_id'] ?? null,
                'Legacy profile revision id is required.',
            ),
            $batch,
        )));

        if ($legacyRevisionIds === []) {
            $this->importedRevisionIds = [];

            return;
        }

        $eventIds = array_map(
            fn (string $legacyRevisionId): string => $this->eventIdFor(
                new LegacyRecordIdentity('profile_revisions', $legacyRevisionId),
            ),
            $legacyRevisionIds,
        );
        $persistedEventIds = DB::table(EventStore::TABLE)
            ->whereIn('event_id', $eventIds)
            ->pluck('event_id')
            ->map(static fn (mixed $value): string => (string) $value)
            ->all();
        $persistedEventIds = array_flip($persistedEventIds);
        $this->importedRevisionIds = [];

        foreach ($legacyRevisionIds as $legacyRevisionId) {
            $eventId = $this->eventIdFor(new LegacyRecordIdentity('profile_revisions', $legacyRevisionId));

            if (isset($persistedEventIds[$eventId])) {
                $this->importedRevisionIds[$legacyRevisionId] = true;
            }
        }
    }

    protected function skipRow(array $row): ?LegacyRecordIdentity
    {
        $legacyRevisionId = $this->requiredString(
            $row['legacy_revision_id'] ?? null,
            'Legacy profile revision id is required.',
        );
        $recordedAt = $this->normalizeTimestamp($row['created_at'] ?? null);
        $this->rememberWatermark($row['created_at'] ?? null, $legacyRevisionId, $recordedAt);

        if (! isset($this->importedRevisionIds[$legacyRevisionId])) {
            return null;
        }

        return new LegacyRecordIdentity('profile_revisions', $legacyRevisionId);
    }

    protected function mapRow(array $row): LegacyImportAppend
    {
        $legacyRevisionId = $this->requiredString(
            $row['legacy_revision_id'] ?? null,
            'Legacy profile revision id is required.',
        );
        $profileId = $this->requiredString(
            $row['profile_id'] ?? null,
            sprintf(
                'Legacy profile revision [%s] is malformed: profile_id is required for migration.',
                $legacyRevisionId,
            ),
        );

        if (! is_scalar($row['joined_profile_id'] ?? null) || trim((string) $row['joined_profile_id']) === '') {
            throw new \LogicException(sprintf(
                'Legacy profile revision [%s] references missing profile [%s].',
                $legacyRevisionId,
                $profileId,
            ));
        }

        $identity = new LegacyRecordIdentity('profile_revisions', $legacyRevisionId);
        $recordedAt = $this->normalizeTimestamp($row['created_at'] ?? null);
        $this->rememberWatermark($row['created_at'] ?? null, $legacyRevisionId, $recordedAt);
        $normalizedTree = WebsiteProfileTree::normalize(
            LegacyProfileStructuredJsonDecoder::decodeArray(
                $row['tree'] ?? null,
                'revision',
                $legacyRevisionId,
                'tree',
            ),
        );

        return LegacyImportAppend::forEvent(
            aggregateType: Profile::TYPE,
            aggregateId: $profileId,
            identity: $identity,
            event: new ProfileSnapshotImported(
                profileId: $profileId,
                legacyRevisionId: $legacyRevisionId,
                profile: $this->payloads->importedProfilePayloadFromRow([
                    'key' => $row['profile_key'] ?? null,
                    'name' => $row['profile_name'] ?? null,
                    'status' => $row['profile_status'] ?? null,
                    'active_branch' => $row['profile_active_branch'] ?? null,
                    'main_branch_locked' => $row['profile_main_branch_locked'] ?? false,
                    'source' => LegacyProfileStructuredJsonDecoder::decodeArray(
                        $row['profile_source'] ?? null,
                        'revision',
                        $legacyRevisionId,
                        'profile_source',
                    ),
                    'meta' => LegacyProfileStructuredJsonDecoder::decodeArray(
                        $row['profile_meta'] ?? null,
                        'revision',
                        $legacyRevisionId,
                        'profile_meta',
                    ),
                ]),
                branchName: $this->requiredString(
                    $row['branch_name'] ?? null,
                    sprintf(
                        'Legacy profile revision [%s] is malformed: branch_name is required for migration.',
                        $legacyRevisionId,
                    ),
                ),
                parents: $this->normalizeParents(LegacyProfileStructuredJsonDecoder::decodeArray(
                    $row['parents'] ?? null,
                    'revision',
                    $legacyRevisionId,
                    'parents',
                )),
                message: is_scalar($row['message'] ?? null) ? (string) $row['message'] : '',
                actor: LegacyProfileStructuredJsonDecoder::decodeArray(
                    $row['actor'] ?? null,
                    'revision',
                    $legacyRevisionId,
                    'actor',
                ),
                changeSummary: LegacyProfileStructuredJsonDecoder::decodeArray(
                    $row['change_summary'] ?? null,
                    'revision',
                    $legacyRevisionId,
                    'change_summary',
                ),
                treeHash: $this->resolvedTreeHash($row['tree_hash'] ?? null, $normalizedTree),
                tree: $normalizedTree,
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
            'stage' => 'revisions',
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

    private function resolvedTreeHash(mixed $value, array $normalizedTree): string
    {
        $normalized = is_scalar($value) ? trim((string) $value) : '';

        return $normalized !== '' ? $normalized : WebsiteProfileTree::hash($normalizedTree);
    }

    /**
     * @return list<string>
     */
    private function normalizeParents(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $parents = [];

        foreach ($value as $parent) {
            if (! is_scalar($parent)) {
                continue;
            }

            $normalized = trim((string) $parent);

            if ($normalized === '') {
                continue;
            }

            $parents[] = $normalized;
        }

        return array_values(array_unique($parents));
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
