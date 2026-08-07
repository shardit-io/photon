<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Console;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\Profile\Branches\ProfileBranchDirectWritePolicy;
use Init\Photon\Profile\Events\ProfileBranchImported;
use Init\Photon\Profile\Rebuild\ProfileProjectionRebuildDefinition;
use Init\Photon\Profile\Support\ProfileWorkspacePayloadBuilder;
use Init\Photon\Profiles\Support\WebsiteProfileTree;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Migration\LegacyImportAppend;
use Init\Photon\VersionedState\Migration\LegacyImportDefinition;
use Init\Photon\VersionedState\Migration\LegacyImporter;
use Init\Photon\VersionedState\Migration\LegacyImportIdentity;
use Init\Photon\VersionedState\Migration\LegacyImportSource;
use Init\Photon\VersionedState\Migration\LegacyRecordIdentity;
use Init\Photon\VersionedState\Releases\Events\ReleaseCancelled;
use Init\Photon\VersionedState\Releases\Events\ReleasePublished;
use Init\Photon\VersionedState\Releases\Release;

final class ProfileImportLegacyBranchesCommand extends LegacyImporter
{
    private const RELEASE_NAMESPACE = '7eb71e59-4d6a-5f17-a348-bf7fe7c76315';

    protected $signature = 'profile:import-legacy:branches
        {--after-recorded-at= : Internal resume watermark for audit-and-swap convergence loops.}
        {--after-id= : Internal resume watermark for audit-and-swap convergence loops.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Internal runtime for importing legacy profile branches into versioned-state events.';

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
     * @var array<string, array<string, mixed>>
     */
    private array $runtimeImportStatesByBranchId = [];

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $fingerprintCandidatesByBranchId = [];

    /**
     * @var array<string, string>
     */
    private array $runtimeBranchFingerprintsById = [];

    /**
     * @var array<string, array{version:int,status:string}>
     */
    private array $releaseStates = [];

    /**
     * @var array<string, true>
     */
    private array $missingReleaseIds = [];

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $hydratedRowsByBranchId = [];

    /**
     * @var array<string, array{branchState:string,fingerprint:string}>
     */
    private array $latestImportedBranchesById = [];

    public function __construct(
        private readonly EventStore $events,
        private readonly ConnectionInterface $db,
        private readonly ProfileProjectionRebuildDefinition $rebuildDefinition,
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
        $this->runtimeImportStatesByBranchId = [];
        $this->fingerprintCandidatesByBranchId = [];
        $this->runtimeBranchFingerprintsById = [];
        $this->releaseStates = [];
        $this->missingReleaseIds = [];
        $this->hydratedRowsByBranchId = [];
        $this->latestImportedBranchesById = [];

        return null;
    }

    protected function definition(): LegacyImportDefinition
    {
        $query = DB::query()
            ->from('photon_profile_branches as branches')
            ->select([
                'branches.id as legacy_branch_id',
                'branches.updated_at as branch_updated_at',
            ]);

        $this->applyResumeFilter($query, $this->runtimeResumeFrom ?? $this->resolvedResumeWatermark());

        return LegacyImportDefinition::make('profile.legacy_branch_import')
            ->source(LegacyImportSource::eloquent(
                'profile_branches',
                $query
                    ->orderBy('branches.updated_at')
                    ->orderBy('branches.id'),
            ))
            ->batchSize(250)
            ->progressEvery(50);
    }

    protected function importActor(): string
    {
        return 'migration:profile-branches';
    }

    /**
     * @param  list<array<string, mixed>>  $batch
     */
    protected function beforeBatch(array $batch): void
    {
        $candidateBranchIds = $this->candidateBranchIds($batch);

        $this->fingerprintCandidatesByBranchId = $this->fingerprintCandidateRows($candidateBranchIds);
        $this->latestImportedBranchesById = $this->latestImportedBranchesForBatch(
            array_keys($this->fingerprintCandidatesByBranchId),
        );
        $this->runtimeBranchFingerprintsById = [];
        $branchesNeedingHydration = [];

        foreach ($this->fingerprintCandidatesByBranchId as $legacyBranchId => $candidate) {
            $fingerprint = $this->branchFingerprintFromCandidate($candidate, $legacyBranchId);

            if ($fingerprint !== null) {
                $this->runtimeBranchFingerprintsById[$legacyBranchId] = $fingerprint;
            }

            $latestImported = $this->latestImportedBranchesById[$legacyBranchId] ?? null;

            if ($latestImported === null || $latestImported['fingerprint'] !== $fingerprint) {
                $branchesNeedingHydration[] = $legacyBranchId;
            }
        }

        $this->hydratedRowsByBranchId = $this->hydrateCandidateRows($branchesNeedingHydration);
        $this->primeReleaseStatesForBatch(
            $branchesNeedingHydration,
            $this->latestImportedBranchesById,
        );
        $this->runtimeImportStatesByBranchId = [];
    }

    protected function skipRow(array $row): ?LegacyRecordIdentity
    {
        $legacyBranchId = $this->requiredString(
            $row['legacy_branch_id'] ?? null,
            'Legacy profile branch id is required.',
        );
        $recordedAt = $this->normalizeTimestamp($row['branch_updated_at'] ?? null);
        $this->runtimeWatermark = $this->rememberWatermark(
            $row['branch_updated_at'] ?? null,
            $legacyBranchId,
            $recordedAt,
        );
        $latestImported = $this->latestImportedBranchesById[$legacyBranchId] ?? null;
        $fingerprint = $this->runtimeBranchFingerprintsById[$legacyBranchId] ?? null;

        if ($latestImported === null || ! is_string($fingerprint) || trim($fingerprint) === '') {
            return null;
        }

        if ($latestImported['fingerprint'] !== $fingerprint) {
            return null;
        }

        return new LegacyRecordIdentity('profile_branches', $legacyBranchId);
    }

    protected function mapRow(array $row): LegacyImportAppend
    {
        $legacyBranchId = $this->requiredString(
            $row['legacy_branch_id'] ?? null,
            'Legacy profile branch id is required.',
        );
        $state = $this->resolvedBranchImportState($legacyBranchId);
        $latestImported = $this->latestImportedBranchesById[$legacyBranchId] ?? null;

        return LegacyImportAppend::forEvent(
            aggregateType: Profile::TYPE,
            aggregateId: $state['profileId'],
            identity: new LegacyRecordIdentity('profile_branches', $legacyBranchId),
            event: $state['event'],
            expectedAggregateVersion: null,
            effectiveAt: $state['recordedAt'],
            recordedAt: $state['recordedAt'],
            context: [
                'branchName' => $state['branchName'],
                'branchState' => $state['branchState'],
                'branchFingerprint' => $state['branchFingerprint'],
                'legacyEventToken' => $state['legacyEventToken'],
                'payloadHash' => $state['payloadHash'],
                'profileName' => (string) ($state['profile']['name'] ?? ''),
                'releaseId' => $state['releaseId'],
                'latestImported' => $latestImported,
            ],
            eventIdentity: new LegacyRecordIdentity('profile_branches', $state['legacyEventToken']),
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
            'stage' => 'branches',
            'resumeFrom' => $this->runtimeResumeFrom,
            'watermark' => $this->runtimeWatermark,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  'imported'|'skipped'  $result
     */
    protected function afterAppend(array $row, LegacyImportAppend $append, string $result): void
    {
        if ($result !== 'imported') {
            return;
        }

        $branchState = $append->context['branchState'] ?? null;
        $fingerprint = $append->context['branchFingerprint'] ?? null;

        if (! is_string($branchState) || ! is_string($fingerprint) || trim($fingerprint) === '') {
            return;
        }

        $this->latestImportedBranchesById[$append->identity->legacyRecordId] = [
            'branchState' => $branchState,
            'fingerprint' => $fingerprint,
        ];
    }

    /**
     * @return 'imported'|'skipped'
     */
    protected function appendLegacyEvent(
        EventStore $events,
        CausationContext $causation,
        string $operationId,
        LegacyImportAppend $append,
    ): string {
        $legacyBranchId = $append->identity->legacyRecordId;
        $releaseId = $this->requiredString(
            $append->context['releaseId'] ?? null,
            sprintf('Legacy profile branch [%s] is missing a synthetic release id.', $legacyBranchId),
        );
        $branchName = $this->requiredString(
            $append->context['branchName'] ?? null,
            sprintf('Legacy profile branch [%s] is missing a branch name.', $legacyBranchId),
        );
        $branchState = $this->requiredString(
            $append->context['branchState'] ?? null,
            sprintf('Legacy profile branch [%s] is missing a branch state.', $legacyBranchId),
        );
        $profileName = is_scalar($append->context['profileName'] ?? null)
            ? trim((string) $append->context['profileName'])
            : '';
        $latestImported = $append->context['latestImported'] ?? null;

        if ($latestImported !== null && ! is_array($latestImported)) {
            throw new \LogicException(sprintf(
                'Legacy profile branch [%s] produced malformed latest import state.',
                $legacyBranchId,
            ));
        }

        try {
            $causation->withCommand(
                (string) Str::uuid7(),
                function () use (
                    $append,
                    $branchName,
                    $branchState,
                    $events,
                    $latestImported,
                    $legacyBranchId,
                    $operationId,
                    $profileName,
                    $releaseId,
                ): void {
                    $this->connection()->transaction(function () use (
                        $append,
                        $branchName,
                        $branchState,
                        $events,
                        $latestImported,
                        $legacyBranchId,
                        $operationId,
                        $profileName,
                        $releaseId,
                    ): void {
                        if ($latestImported === null) {
                            $this->ensureMutableRelease(
                                $operationId,
                                $releaseId,
                                $legacyBranchId,
                                $profileName,
                                $branchName,
                            );
                        }

                        $events->append(
                            $append->event,
                            $append->aggregateType,
                            $append->aggregateId,
                            $append->expectedAggregateVersion,
                            new AppendContext(
                                releaseId: $this->appendReleaseIdForImport($latestImported, $releaseId),
                                operationId: $operationId,
                                effectiveAt: $append->effectiveAt,
                                recordedAt: $append->recordedAt,
                            ),
                        );

                        if ($latestImported === null) {
                            $this->finalizeReleaseState(
                                $operationId,
                                $releaseId,
                                $branchState,
                                $append->recordedAt ?? new DateTimeImmutable('now', new DateTimeZone('UTC')),
                            );

                            return;
                        }

                        $this->applyReimportedReleaseTransitionIfNeeded(
                            $operationId,
                            $releaseId,
                            $legacyBranchId,
                            $this->requiredString(
                                $latestImported['branchState'] ?? null,
                                sprintf('Latest imported branch state is missing for legacy branch [%s].', $legacyBranchId),
                            ),
                            $branchState,
                            $append->recordedAt ?? new DateTimeImmutable('now', new DateTimeZone('UTC')),
                        );
                    });
                },
                actor: $this->importActor(),
            );
        } catch (QueryException $exception) {
            if ($this->isDuplicateLegacyImport($append, $exception)) {
                return 'skipped';
            }

            throw $exception;
        }

        return 'imported';
    }

    /**
     * @param  array{branchState:string,fingerprint:string}|null  $latestImported
     */
    private function appendReleaseIdForImport(?array $latestImported, string $releaseId): ?string
    {
        if ($latestImported === null) {
            return $releaseId;
        }

        return $latestImported['branchState'] === ProfileBranchImported::STATE_DRAFT
            ? $releaseId
            : null;
    }

    /**
     * @param  list<array<string, mixed>>  $batch
     * @return list<string>
     */
    private function candidateBranchIds(array $batch): array
    {
        return array_values(array_unique(array_map(
            fn (array $row): string => $this->requiredString(
                $row['legacy_branch_id'] ?? null,
                'Legacy profile branch id is required.',
            ),
            $batch,
        )));
    }

    /**
     * @param  list<string>  $branchIds
     * @return array<string, array<string, mixed>>
     */
    private function fingerprintCandidateRows(array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }

        $rows = DB::query()
            ->from('photon_profile_branches as branches')
            ->leftJoin('photon_profiles as profiles', 'profiles.id', '=', 'branches.profile_id')
            ->leftJoin('photon_profile_revisions as revisions', 'revisions.id', '=', 'branches.head_revision_id')
            ->whereIn('branches.id', $branchIds)
            ->select([
                'branches.id as legacy_branch_id',
                'branches.profile_id',
                'branches.name as branch_name',
                'branches.head_revision_id',
                'branches.created_from_revision_id',
                'branches.is_main',
                'branches.is_locked',
                'branches.direct_write_policy',
                'branches.created_by',
                'branches.meta',
                'profiles.id as joined_profile_id',
                'profiles.key as profile_key',
                'profiles.name as profile_name',
                'profiles.status as profile_status',
                'profiles.active_branch as profile_active_branch',
                'profiles.main_branch_locked as profile_main_branch_locked',
                'profiles.source as profile_source',
                'profiles.meta as profile_meta',
                'revisions.id as resolved_head_revision_id',
                'revisions.tree_hash as head_tree_hash',
            ])
            ->get();

        $candidates = [];

        foreach ($rows as $row) {
            $normalized = (array) $row;
            $candidates[$this->requiredString($normalized['legacy_branch_id'] ?? null, 'Legacy profile branch id is required.')] = $normalized;
        }

        return $candidates;
    }

    /**
     * @param  list<string>  $branchIds
     * @return array<string, array<string, mixed>>
     */
    private function hydrateCandidateRows(array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }

        $rows = DB::query()
            ->from('photon_profile_branches as branches')
            ->leftJoin('photon_profiles as profiles', 'profiles.id', '=', 'branches.profile_id')
            ->leftJoin('photon_profile_revisions as revisions', 'revisions.id', '=', 'branches.head_revision_id')
            ->whereIn('branches.id', $branchIds)
            ->select([
                'branches.id as legacy_branch_id',
                'branches.profile_id',
                'branches.name as branch_name',
                'branches.head_revision_id',
                'branches.created_from_revision_id',
                'branches.is_main',
                'branches.is_locked',
                'branches.direct_write_policy',
                'branches.created_by',
                'branches.meta',
                'branches.created_at as branch_created_at',
                'branches.updated_at as branch_updated_at',
                'profiles.id as joined_profile_id',
                'profiles.key as profile_key',
                'profiles.name as profile_name',
                'profiles.status as profile_status',
                'profiles.active_branch as profile_active_branch',
                'profiles.main_branch_locked as profile_main_branch_locked',
                'profiles.source as profile_source',
                'profiles.meta as profile_meta',
                'revisions.id as resolved_head_revision_id',
                'revisions.tree_hash as head_tree_hash',
                'revisions.tree as head_tree',
                'revisions.created_at as head_revision_created_at',
            ])
            ->get();

        $hydrated = [];

        foreach ($rows as $row) {
            $normalized = (array) $row;
            $hydrated[$this->requiredString($normalized['legacy_branch_id'] ?? null, 'Legacy profile branch id is required.')] = $normalized;
        }

        return $hydrated;
    }

    /**
     * @param  list<string>  $branchIds
     * @return array<string, array{branchState:string,fingerprint:string}>
     */
    private function latestImportedBranchesForBatch(array $branchIds): array
    {
        $branchIds = array_values(array_filter(
            array_unique($branchIds),
            static fn (string $branchId): bool => trim($branchId) !== '',
        ));

        if ($branchIds === []) {
            return [];
        }

        if ($this->connection()->getDriverName() === 'pgsql') {
            ['sql' => $sql, 'bindings' => $bindings] = $this->pgsqlLatestImportedBranchesQuery($branchIds);
            $rows = $this->connection()->select($sql, $bindings);
        } else {
            $legacyBranchIdSelect = $this->importedLegacyBranchIdSelect('payload');
            $latestImportedBranches = DB::table(EventStore::TABLE)
                ->selectRaw(sprintf(
                    '%s AS legacy_branch_id, MAX(append_order) AS latest_append_order',
                    $legacyBranchIdSelect,
                ))
                ->where('aggregate_type', Profile::TYPE)
                ->where('event_type', ProfileBranchImported::class)
                ->tap(fn (QueryBuilder $query): QueryBuilder => $this->whereImportedLegacyBranchIdIn($query, $branchIds, 'payload'))
                ->groupByRaw($legacyBranchIdSelect);

            $rows = DB::table(EventStore::TABLE.' as imported_branches')
                ->joinSub($latestImportedBranches, 'latest_imported_branches', function ($join): void {
                    $join->on('imported_branches.append_order', '=', 'latest_imported_branches.latest_append_order');
                })
                ->selectRaw(sprintf(
                    '%s',
                    implode(', ', [
                        'latest_imported_branches.legacy_branch_id',
                        $this->importedPayloadStringSelect('imported_branches.payload', 'profileId').' AS profile_id',
                        $this->importedPayloadObjectSelect('imported_branches.payload', 'profile').' AS profile_payload',
                        $this->importedPayloadStringSelect('imported_branches.payload', 'branchName').' AS branch_name',
                        $this->importedPayloadStringSelect('imported_branches.payload', 'branchState').' AS branch_state',
                        $this->importedPayloadStringSelect('imported_branches.payload', 'headRevisionId').' AS head_revision_id',
                        $this->importedPayloadStringSelect('imported_branches.payload', 'createdFromRevisionId').' AS created_from_revision_id',
                        $this->importedPayloadBoolSelect('imported_branches.payload', 'isMain').' AS is_main',
                        $this->importedPayloadBoolSelect('imported_branches.payload', 'isLocked').' AS is_locked',
                        $this->importedPayloadStringSelect('imported_branches.payload', 'directWritePolicy').' AS direct_write_policy',
                        $this->importedPayloadObjectSelect('imported_branches.payload', 'createdBy').' AS created_by_payload',
                        $this->importedPayloadObjectSelect('imported_branches.payload', 'meta').' AS meta_payload',
                        $this->importedPayloadStringSelect('imported_branches.payload', 'treeHash').' AS tree_hash',
                    ]),
                ))
                ->get();
        }

        $latestImported = [];

        foreach ($rows as $row) {
            $legacyBranchId = $this->requiredString(
                $row->legacy_branch_id ?? null,
                'Legacy profile branch id is required.',
            );

            $latestImported[$legacyBranchId] = [
                'branchState' => $this->requiredString(
                    $row->branch_state ?? null,
                    sprintf('Imported profile branch [%s] is missing branchState.', $legacyBranchId),
                ),
                'fingerprint' => $this->branchFingerprint([
                    'profileId' => $this->requiredString(
                        $row->profile_id ?? null,
                        sprintf('Imported profile branch [%s] is missing profileId.', $legacyBranchId),
                    ),
                    'profile' => $this->decodeImportedPayloadObject(
                        $row->profile_payload ?? null,
                        'profile',
                        $legacyBranchId,
                    ),
                    'branchName' => $this->requiredString(
                        $row->branch_name ?? null,
                        sprintf('Imported profile branch [%s] is missing branchName.', $legacyBranchId),
                    ),
                    'branchState' => $this->requiredString(
                        $row->branch_state ?? null,
                        sprintf('Imported profile branch [%s] is missing branchState.', $legacyBranchId),
                    ),
                    'headRevisionId' => $this->requiredString(
                        $row->head_revision_id ?? null,
                        sprintf('Imported profile branch [%s] is missing headRevisionId.', $legacyBranchId),
                    ),
                    'createdFromRevisionId' => $this->nullableRevisionId($row->created_from_revision_id ?? null),
                    'isMain' => $this->normalizeImportedBoolean($row->is_main ?? null),
                    'isLocked' => $this->normalizeImportedBoolean($row->is_locked ?? null),
                    'directWritePolicy' => $this->requiredString(
                        $row->direct_write_policy ?? null,
                        sprintf('Imported profile branch [%s] is missing directWritePolicy.', $legacyBranchId),
                    ),
                    'createdBy' => $this->decodeImportedPayloadObject(
                        $row->created_by_payload ?? null,
                        'createdBy',
                        $legacyBranchId,
                    ),
                    'meta' => $this->decodeImportedPayloadObject(
                        $row->meta_payload ?? null,
                        'meta',
                        $legacyBranchId,
                    ),
                    'treeHash' => $this->requiredString(
                        $row->tree_hash ?? null,
                        sprintf('Imported profile branch [%s] is missing treeHash.', $legacyBranchId),
                    ),
                ]),
            ];
        }

        return $latestImported;
    }

    /**
     * @param  list<string>  $branchIds
     * @return array{sql:string,bindings:list<mixed>}
     */
    private function pgsqlLatestImportedBranchesQuery(array $branchIds): array
    {
        $statements = [];
        $bindings = [];

        foreach ($branchIds as $branchId) {
            $statements[] = sprintf(
                <<<'SQL'
                (
                    SELECT
                        ? AS legacy_branch_id,
                        jsonb_extract_path_text(payload, 'profileId') AS profile_id,
                        jsonb_extract_path(payload, 'profile')::text AS profile_payload,
                        jsonb_extract_path_text(payload, 'branchName') AS branch_name,
                        jsonb_extract_path_text(payload, 'branchState') AS branch_state,
                        jsonb_extract_path_text(payload, 'headRevisionId') AS head_revision_id,
                        jsonb_extract_path_text(payload, 'createdFromRevisionId') AS created_from_revision_id,
                        jsonb_extract_path_text(payload, 'isMain') AS is_main,
                        jsonb_extract_path_text(payload, 'isLocked') AS is_locked,
                        jsonb_extract_path_text(payload, 'directWritePolicy') AS direct_write_policy,
                        jsonb_extract_path(payload, 'createdBy')::text AS created_by_payload,
                        jsonb_extract_path(payload, 'meta')::text AS meta_payload,
                        jsonb_extract_path_text(payload, 'treeHash') AS tree_hash
                    FROM %s
                    WHERE aggregate_type = ?
                      AND event_type = ?
                      AND jsonb_extract_path_text(payload, 'legacyBranchId') = ?
                    ORDER BY append_order DESC
                    LIMIT 1
                )
                SQL,
                EventStore::TABLE,
            );
            $bindings[] = $branchId;
            $bindings[] = Profile::TYPE;
            $bindings[] = ProfileBranchImported::class;
            $bindings[] = $branchId;
        }

        return [
            'sql' => implode(' UNION ALL ', $statements),
            'bindings' => $bindings,
        ];
    }

    /**
     * @return array{
     *     branchName:string,
     *     branchState:string,
     *     branchFingerprint:string,
     *     event:ProfileBranchImported,
     *     legacyEventToken:string,
     *     payloadHash:string,
     *     profile:array<string, mixed>,
     *     profileId:string,
     *     recordedAt:DateTimeImmutable,
     *     releaseId:string
     * }
     */
    private function resolvedBranchImportState(string $legacyBranchId): array
    {
        $state = $this->runtimeImportStatesByBranchId[$legacyBranchId] ?? null;

        if (is_array($state)) {
            return $state;
        }

        $hydrated = $this->hydratedRowsByBranchId[$legacyBranchId] ?? null;

        if ($hydrated === null) {
            throw new \LogicException(sprintf(
                'Legacy profile branch [%s] could not load its full payload for migration.',
                $legacyBranchId,
            ));
        }

        $state = $this->resolveImportState($hydrated, $legacyBranchId);
        $this->runtimeImportStatesByBranchId[$legacyBranchId] = $state;

        return $state;
    }

    /**
     * @param  list<string>  $branchIds
     * @param  array<string, array{branchState:string,fingerprint:string}>  $latestImportedBranchesById
     */
    private function primeReleaseStatesForBatch(
        array $branchIds,
        array $latestImportedBranchesById,
    ): void {
        $releaseIds = [];

        foreach ($branchIds as $legacyBranchId) {
            if (isset($latestImportedBranchesById[$legacyBranchId])) {
                continue;
            }

            $releaseIds[] = $this->releaseIdForLegacyBranch($legacyBranchId);
        }

        if ($releaseIds === []) {
            return;
        }

        $releaseIds = array_values(array_unique($releaseIds));
        $loadedReleaseIds = [];
        $releases = DB::table('releases')
            ->whereIn('id', $releaseIds)
            ->get(['id', 'aggregate_version', 'status']);

        foreach ($releases as $release) {
            $releaseId = (string) $release->id;
            $loadedReleaseIds[$releaseId] = true;
            $this->releaseStates[$releaseId] = [
                'version' => max(0, (int) ($release->aggregate_version ?? 0)),
                'status' => (string) $release->status,
            ];
        }

        foreach ($releaseIds as $releaseId) {
            if (! isset($loadedReleaseIds[$releaseId])) {
                $this->missingReleaseIds[$releaseId] = true;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $hydrated
     * @param  array<string, mixed>  $payload
     * @return array{
     *     branchName:string,
     *     branchState:string,
     *     branchFingerprint:string,
     *     event:ProfileBranchImported,
     *     legacyEventToken:string,
     *     payloadHash:string,
     *     profile:array<string, mixed>,
     *     profileId:string,
     *     recordedAt:DateTimeImmutable,
     *     releaseId:string
     * }
     */
    private function resolveImportState(
        array $hydrated,
        string $legacyBranchId,
    ): array {
        $profileId = $this->requiredString(
            $hydrated['profile_id'] ?? null,
            sprintf(
                'Legacy profile branch [%s] is malformed: profile_id is required for migration.',
                $legacyBranchId,
            ),
        );

        if (! is_scalar($hydrated['joined_profile_id'] ?? null) || trim((string) $hydrated['joined_profile_id']) === '') {
            throw new \LogicException(sprintf(
                'Legacy profile branch [%s] references missing profile [%s].',
                $legacyBranchId,
                $profileId,
            ));
        }

        $headRevisionId = $this->requiredString(
            $hydrated['head_revision_id'] ?? null,
            sprintf(
                'Legacy profile branch [%s] is missing [head_revision_id].',
                $legacyBranchId,
            ),
        );

        if (! is_scalar($hydrated['resolved_head_revision_id'] ?? null) || trim((string) $hydrated['resolved_head_revision_id']) === '') {
            throw new \LogicException(sprintf(
                'Legacy profile branch [%s] references missing head revision [%s].',
                $legacyBranchId,
                $headRevisionId,
            ));
        }

        $candidate = $this->fingerprintCandidatesByBranchId[$legacyBranchId] ?? [];
        $recordedAt = $this->normalizeTimestamp(
            $hydrated['branch_updated_at'] ?? $hydrated['branch_created_at'] ?? $hydrated['head_revision_created_at'] ?? null,
        );
        $directWritePolicy = $this->normalizeDirectWritePolicy(
            $hydrated['direct_write_policy'] ?? null,
            $legacyBranchId,
        );
        $normalizedTree = WebsiteProfileTree::normalize(
            $this->decodeStructuredJsonArray($hydrated['head_tree'] ?? null, 'head_tree', $legacyBranchId),
        );
        $branchName = $this->requiredString(
            $hydrated['branch_name'] ?? null,
            sprintf(
                'Legacy profile branch [%s] is malformed: name is required for migration.',
                $legacyBranchId,
            ),
        );
        $branchState = $this->branchState(
            $this->requiredString(
                $hydrated['profile_status'] ?? null,
                sprintf('Legacy profile branch [%s] is missing the parent profile status.', $legacyBranchId),
            ),
            $this->requiredString(
                $hydrated['profile_active_branch'] ?? null,
                sprintf('Legacy profile branch [%s] is missing the parent active branch.', $legacyBranchId),
            ),
            $branchName,
            $directWritePolicy,
            $legacyBranchId,
        );
        $profilePayload = $this->payloads->importedProfilePayloadFromRow([
            'key' => $hydrated['profile_key'] ?? null,
            'name' => $hydrated['profile_name'] ?? null,
            'status' => $hydrated['profile_status'] ?? null,
            'active_branch' => $hydrated['profile_active_branch'] ?? null,
            'main_branch_locked' => $hydrated['profile_main_branch_locked'] ?? false,
            'source' => $this->decodeStructuredJsonArray($hydrated['profile_source'] ?? null, 'profile_source', $legacyBranchId),
            'meta' => $this->decodeStructuredJsonArray($hydrated['profile_meta'] ?? null, 'profile_meta', $legacyBranchId),
        ]);
        $releaseId = $this->releaseIdForLegacyBranch($legacyBranchId);
        $payload = [
            'profileId' => $profileId,
            'legacyBranchId' => $legacyBranchId,
            'releaseId' => $releaseId,
            'profile' => $profilePayload,
            'branchName' => $branchName,
            'branchState' => $branchState,
            'headRevisionId' => $headRevisionId,
            'createdFromRevisionId' => $this->nullableRevisionId($hydrated['created_from_revision_id'] ?? null),
            'isMain' => (bool) ($hydrated['is_main'] ?? false),
            'isLocked' => (bool) ($hydrated['is_locked'] ?? false),
            'directWritePolicy' => $directWritePolicy,
            'createdBy' => $this->decodeStructuredJsonArray($hydrated['created_by'] ?? null, 'created_by', $legacyBranchId),
            'meta' => $this->decodeStructuredJsonArray($hydrated['meta'] ?? null, 'meta', $legacyBranchId),
            'treeHash' => $this->resolvedTreeHash($hydrated['head_tree_hash'] ?? null, $normalizedTree),
            'tree' => $normalizedTree,
        ];
        $branchFingerprint = $this->runtimeBranchFingerprintsById[$legacyBranchId]
            ?? $this->branchFingerprintFromCandidate($candidate, $legacyBranchId)
            ?? $this->branchFingerprint([
                'profileId' => $payload['profileId'],
                'profile' => $payload['profile'],
                'branchName' => $payload['branchName'],
                'branchState' => $payload['branchState'],
                'headRevisionId' => $payload['headRevisionId'],
                'createdFromRevisionId' => $payload['createdFromRevisionId'],
                'isMain' => $payload['isMain'],
                'isLocked' => $payload['isLocked'],
                'directWritePolicy' => $payload['directWritePolicy'],
                'createdBy' => $payload['createdBy'],
                'meta' => $payload['meta'],
                'treeHash' => $payload['treeHash'],
            ]);
        $payloadHash = $this->branchPayloadHash($payload);
        $legacyEventToken = $this->legacyEventToken($legacyBranchId, $recordedAt, $payloadHash);
        $sourceIdentity = new LegacyRecordIdentity('profile_branches', $legacyBranchId);
        $eventIdentity = new LegacyRecordIdentity('profile_branches', $legacyEventToken);
        $event = new ProfileBranchImported(
            profileId: $payload['profileId'],
            legacyBranchId: $payload['legacyBranchId'],
            releaseId: $payload['releaseId'],
            profile: $payload['profile'],
            branchName: $payload['branchName'],
            branchState: $payload['branchState'],
            headRevisionId: $payload['headRevisionId'],
            createdFromRevisionId: $payload['createdFromRevisionId'],
            isMain: $payload['isMain'],
            isLocked: $payload['isLocked'],
            directWritePolicy: $payload['directWritePolicy'],
            createdBy: $payload['createdBy'],
            meta: $payload['meta'],
            treeHash: $payload['treeHash'],
            tree: $payload['tree'],
            eventId: $this->eventIdFor($eventIdentity),
            metadata: $this->legacyMetadata($sourceIdentity),
        );

        return [
            'branchName' => $payload['branchName'],
            'branchState' => $payload['branchState'],
            'branchFingerprint' => $branchFingerprint,
            'event' => $event,
            'legacyEventToken' => $legacyEventToken,
            'payloadHash' => $payloadHash,
            'profile' => $profilePayload,
            'profileId' => $profileId,
            'recordedAt' => $recordedAt,
            'releaseId' => $releaseId,
        ];
    }

    private function ensureMutableRelease(
        string $operationId,
        string $releaseId,
        string $legacyBranchId,
        string $profileName,
        string $branchName,
    ): void {
        $state = $this->releaseProjectionState(
            $operationId,
            $releaseId,
            $legacyBranchId,
            $profileName,
            $branchName,
        );

        if ($state['status'] !== Release::STATUS_DRAFT) {
            throw new \LogicException(sprintf(
                'Legacy profile branch [%s] maps to non-mutable release [%s] with status [%s].',
                $legacyBranchId,
                $releaseId,
                $state['status'],
            ));
        }
    }

    private function finalizeReleaseState(
        string $operationId,
        string $releaseId,
        string $branchState,
        DateTimeImmutable $at,
    ): void {
        if ($branchState === ProfileBranchImported::STATE_DRAFT) {
            return;
        }

        $state = $this->releaseStates[$releaseId] ?? null;

        if ($state === null) {
            throw new \LogicException(sprintf(
                'Synthetic release [%s] is missing after branch import staging.',
                $releaseId,
            ));
        }

        if ($branchState === ProfileBranchImported::STATE_PUBLISHED) {
            $this->appendReleaseEvent(
                $operationId,
                $releaseId,
                $state['version'],
                new ReleasePublished(publishedAt: $at),
                $at,
            );

            $this->releaseStates[$releaseId] = [
                'version' => $state['version'] + 1,
                'status' => Release::STATUS_PUBLISHED,
            ];

            return;
        }

        $this->appendReleaseEvent(
            $operationId,
            $releaseId,
            $state['version'],
            new ReleaseCancelled(reason: 'Imported archived profile branch.', cancelledAt: $at),
            $at,
        );

        $this->releaseStates[$releaseId] = [
            'version' => $state['version'] + 1,
            'status' => Release::STATUS_CANCELLED,
        ];
    }

    private function applyReimportedReleaseTransitionIfNeeded(
        string $operationId,
        string $releaseId,
        string $legacyBranchId,
        string $previousBranchState,
        string $currentBranchState,
        DateTimeImmutable $at,
    ): void {
        if ($previousBranchState === $currentBranchState) {
            return;
        }

        $state = $this->loadExistingReleaseState($releaseId, $legacyBranchId);

        if ($previousBranchState === ProfileBranchImported::STATE_DRAFT) {
            if ($state['status'] !== Release::STATUS_DRAFT) {
                throw new \LogicException(sprintf(
                    'Legacy profile branch [%s] expected draft release [%s] before transition, but status is [%s].',
                    $legacyBranchId,
                    $releaseId,
                    $state['status'],
                ));
            }

            $this->finalizeReleaseState(
                $operationId,
                $releaseId,
                $currentBranchState,
                $at,
            );

            return;
        }

        throw new \LogicException(sprintf(
            'Legacy profile branch [%s] changed state from [%s] to [%s] after the first import pass, which is not supported.',
            $legacyBranchId,
            $previousBranchState,
            $currentBranchState,
        ));
    }

    /**
     * @return array{version:int,status:string}
     */
    private function loadExistingReleaseState(string $releaseId, string $legacyBranchId): array
    {
        if (isset($this->releaseStates[$releaseId])) {
            return $this->releaseStates[$releaseId];
        }

        $release = DB::table('releases')
            ->where('id', $releaseId)
            ->first(['id', 'aggregate_version', 'status']);

        if ($release === null) {
            throw new \LogicException(sprintf(
                'Synthetic release [%s] is missing for re-imported legacy branch [%s].',
                $releaseId,
                $legacyBranchId,
            ));
        }

        return $this->releaseStates[$releaseId] = [
            'version' => max(0, (int) ($release->aggregate_version ?? 0)),
            'status' => (string) $release->status,
        ];
    }

    /**
     * @return array{version:int,status:string}
     */
    private function releaseProjectionState(
        string $operationId,
        string $releaseId,
        string $legacyBranchId,
        string $profileName,
        string $branchName,
    ): array {
        if (isset($this->releaseStates[$releaseId])) {
            return $this->releaseStates[$releaseId];
        }

        if (isset($this->missingReleaseIds[$releaseId])) {
            unset($this->missingReleaseIds[$releaseId]);

            $this->appendReleaseEvent(
                $operationId,
                $releaseId,
                0,
                Release::create($this->releaseName($profileName, $branchName, $legacyBranchId)),
            );

            return $this->releaseStates[$releaseId] = [
                'version' => 1,
                'status' => Release::STATUS_DRAFT,
            ];
        }

        $release = DB::table('releases')
            ->where('id', $releaseId)
            ->first(['id', 'aggregate_version', 'status']);

        if ($release === null) {
            $this->appendReleaseEvent(
                $operationId,
                $releaseId,
                0,
                Release::create($this->releaseName($profileName, $branchName, $legacyBranchId)),
            );

            return $this->releaseStates[$releaseId] = [
                'version' => 1,
                'status' => Release::STATUS_DRAFT,
            ];
        }

        return $this->releaseStates[$releaseId] = [
            'version' => max(0, (int) ($release->aggregate_version ?? 0)),
            'status' => (string) $release->status,
        ];
    }

    private function appendReleaseEvent(
        string $operationId,
        string $releaseId,
        int $expectedVersion,
        Event $event,
        ?DateTimeImmutable $at = null,
    ): void {
        $this->events->append(
            $event,
            Release::TYPE,
            $releaseId,
            $expectedVersion,
            new AppendContext(
                operationId: $operationId,
                effectiveAt: $at,
                recordedAt: $at,
            ),
        );
    }

    private function branchState(
        string $profileStatus,
        string $activeBranch,
        string $branchName,
        string $directWritePolicy,
        string $legacyBranchId,
    ): string {
        if ($profileStatus === 'active' && $activeBranch === $branchName) {
            return ProfileBranchImported::STATE_PUBLISHED;
        }

        if ($directWritePolicy === ProfileBranchDirectWritePolicy::FORBIDDEN) {
            return ProfileBranchImported::STATE_ARCHIVED;
        }

        if ($directWritePolicy === ProfileBranchDirectWritePolicy::ALLOWED) {
            return ProfileBranchImported::STATE_DRAFT;
        }

        throw new \LogicException(sprintf(
            'Legacy profile branch [%s] resolved to an unsupported direct_write_policy [%s].',
            $legacyBranchId,
            $directWritePolicy,
        ));
    }

    private function releaseIdForLegacyBranch(string $legacyBranchId): string
    {
        $hash = sha1($this->uuidToBytes(self::RELEASE_NAMESPACE).$legacyBranchId);

        return $this->bytesToUuid(
            substr($hash, 0, 8)
            .substr($hash, 8, 4)
            .'5'.substr($hash, 13, 3)
            .dechex((hexdec($hash[16]) & 0x3) | 0x8).substr($hash, 17, 3)
            .substr($hash, 20, 12),
        );
    }

    private function releaseName(string $profileName, string $branchName, string $legacyBranchId): string
    {
        return sprintf(
            'Imported profile branch %s/%s (%s)',
            trim($profileName) !== '' ? $profileName : 'Profile',
            $branchName,
            $legacyBranchId,
        );
    }

    private function resolvedTreeHash(mixed $value, array $normalizedTree): string
    {
        $normalized = is_scalar($value) ? trim((string) $value) : '';

        return $normalized !== '' ? $normalized : WebsiteProfileTree::hash($normalizedTree);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeStructuredJsonArray(mixed $value, string $field, string $legacyBranchId): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || trim($value) === '') {
            throw new \LogicException(sprintf(
                'Legacy profile branch [%s] has malformed %s: expected a JSON object or array.',
                $legacyBranchId,
                $field,
            ));
        }

        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \LogicException(sprintf(
                'Legacy profile branch [%s] has malformed %s: expected valid JSON.',
                $legacyBranchId,
                $field,
            ), previous: $exception);
        }

        if (! is_array($decoded)) {
            throw new \LogicException(sprintf(
                'Legacy profile branch [%s] has malformed %s: expected a JSON object or array.',
                $legacyBranchId,
                $field,
            ));
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $candidate
     */
    private function branchFingerprintFromCandidate(array $candidate, string $legacyBranchId): ?string
    {
        if ($candidate === []) {
            return null;
        }

        $profileId = $this->requiredString(
            $candidate['profile_id'] ?? null,
            sprintf(
                'Legacy profile branch [%s] is malformed: profile_id is required for migration.',
                $legacyBranchId,
            ),
        );

        if (! is_scalar($candidate['joined_profile_id'] ?? null) || trim((string) $candidate['joined_profile_id']) === '') {
            throw new \LogicException(sprintf(
                'Legacy profile branch [%s] references missing profile [%s].',
                $legacyBranchId,
                $profileId,
            ));
        }

        $headRevisionId = $this->requiredString(
            $candidate['head_revision_id'] ?? null,
            sprintf(
                'Legacy profile branch [%s] is missing [head_revision_id].',
                $legacyBranchId,
            ),
        );

        if (! is_scalar($candidate['resolved_head_revision_id'] ?? null) || trim((string) $candidate['resolved_head_revision_id']) === '') {
            throw new \LogicException(sprintf(
                'Legacy profile branch [%s] references missing head revision [%s].',
                $legacyBranchId,
                $headRevisionId,
            ));
        }

        $treeHash = is_scalar($candidate['head_tree_hash'] ?? null)
            ? trim((string) $candidate['head_tree_hash'])
            : '';

        if ($treeHash === '') {
            return null;
        }

        $directWritePolicy = $this->normalizeDirectWritePolicy(
            $candidate['direct_write_policy'] ?? null,
            $legacyBranchId,
        );
        $branchName = $this->requiredString(
            $candidate['branch_name'] ?? null,
            sprintf(
                'Legacy profile branch [%s] is malformed: name is required for migration.',
                $legacyBranchId,
            ),
        );
        $branchState = $this->branchState(
            $this->requiredString(
                $candidate['profile_status'] ?? null,
                sprintf('Legacy profile branch [%s] is missing the parent profile status.', $legacyBranchId),
            ),
            $this->requiredString(
                $candidate['profile_active_branch'] ?? null,
                sprintf('Legacy profile branch [%s] is missing the parent active branch.', $legacyBranchId),
            ),
            $branchName,
            $directWritePolicy,
            $legacyBranchId,
        );

        return $this->branchFingerprint([
            'profileId' => $profileId,
            'profile' => $this->payloads->importedProfilePayloadFromRow([
                'key' => $candidate['profile_key'] ?? null,
                'name' => $candidate['profile_name'] ?? null,
                'status' => $candidate['profile_status'] ?? null,
                'active_branch' => $candidate['profile_active_branch'] ?? null,
                'main_branch_locked' => $candidate['profile_main_branch_locked'] ?? false,
                'source' => $this->decodeStructuredJsonArray($candidate['profile_source'] ?? null, 'profile_source', $legacyBranchId),
                'meta' => $this->decodeStructuredJsonArray($candidate['profile_meta'] ?? null, 'profile_meta', $legacyBranchId),
            ]),
            'branchName' => $branchName,
            'branchState' => $branchState,
            'headRevisionId' => $headRevisionId,
            'createdFromRevisionId' => $this->nullableRevisionId($candidate['created_from_revision_id'] ?? null),
            'isMain' => (bool) ($candidate['is_main'] ?? false),
            'isLocked' => (bool) ($candidate['is_locked'] ?? false),
            'directWritePolicy' => $directWritePolicy,
            'createdBy' => $this->decodeStructuredJsonArray($candidate['created_by'] ?? null, 'created_by', $legacyBranchId),
            'meta' => $this->decodeStructuredJsonArray($candidate['meta'] ?? null, 'meta', $legacyBranchId),
            'treeHash' => $treeHash,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeImportedPayloadObject(mixed $value, string $field, string $legacyBranchId): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || trim($value) === '') {
            throw new \LogicException(sprintf(
                'Imported profile branch [%s] is missing %s.',
                $legacyBranchId,
                $field,
            ));
        }

        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \LogicException(sprintf(
                'Imported profile branch [%s] has malformed %s.',
                $legacyBranchId,
                $field,
            ), previous: $exception);
        }

        if (! is_array($decoded)) {
            throw new \LogicException(sprintf(
                'Imported profile branch [%s] has malformed %s.',
                $legacyBranchId,
                $field,
            ));
        }

        return $decoded;
    }

    private function normalizeImportedBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        if (! is_string($value)) {
            return false;
        }

        return in_array(strtolower(trim($value)), ['1', 'true', 't', 'yes'], true);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function branchPayloadHash(array $payload): string
    {
        return sha1(json_encode($this->canonicalizeForHash($payload), JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $fingerprint
     */
    private function branchFingerprint(array $fingerprint): string
    {
        return sha1(json_encode($this->canonicalizeForHash($fingerprint), JSON_THROW_ON_ERROR));
    }

    private function canonicalizeForHash(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $isList = array_is_list($value);

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalizeForHash($item);
        }

        if (! $isList) {
            ksort($value);
        }

        return $value;
    }

    private function legacyEventToken(
        string $legacyBranchId,
        DateTimeImmutable $recordedAt,
        string $payloadHash,
    ): string {
        return sprintf(
            '%s@%s#%s',
            $legacyBranchId,
            $recordedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.uP'),
            $payloadHash,
        );
    }

    /**
     * @return array{recordedAt:string,id:string}
     */
    private function rememberWatermark(
        mixed $rawTimestamp,
        string $legacyRecordId,
        DateTimeImmutable $fallback,
    ): array {
        $recordedAt = is_scalar($rawTimestamp) && trim((string) $rawTimestamp) !== ''
            ? trim((string) $rawTimestamp)
            : $fallback->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');

        return [
            'recordedAt' => $recordedAt,
            'id' => $legacyRecordId,
        ];
    }

    private function nullableRevisionId(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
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

    private function applyResumeFilter(QueryBuilder $query, ?array $resumeFrom): void
    {
        if ($resumeFrom === null) {
            return;
        }

        $query->whereRaw(
            '(branches.updated_at, branches.id) > (?, ?)',
            [$resumeFrom['recordedAt'], $resumeFrom['id']],
        );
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

    private function assertLegacyImportAllowed(): ?int
    {
        $liveTarget = $this->rebuildDefinition->currentLiveTarget();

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

    private function normalizeDirectWritePolicy(mixed $value, string $legacyBranchId): string
    {
        try {
            return ProfileBranchDirectWritePolicy::normalizeForStorage($value);
        } catch (\InvalidArgumentException $exception) {
            throw new \LogicException(sprintf(
                'Legacy profile branch [%s] has unsupported direct_write_policy [%s].',
                $legacyBranchId,
                $this->describeDirectWritePolicy($value),
            ), previous: $exception);
        }
    }

    private function describeDirectWritePolicy(mixed $value): string
    {
        if (! is_scalar($value)) {
            return get_debug_type($value);
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? '(empty)' : $normalized;
    }

    private function requiredString(mixed $value, string $message): string
    {
        $normalized = is_scalar($value) ? trim((string) $value) : '';

        if ($normalized === '') {
            throw new \LogicException($message);
        }

        return $normalized;
    }

    private function importedLegacyBranchIdSelect(string $column): string
    {
        return match ($this->connection()->getDriverName()) {
            'pgsql' => sprintf("jsonb_extract_path_text(%s, 'legacyBranchId')", $column),
            'sqlite' => sprintf("json_extract(%s, '$.legacyBranchId')", $column),
            'sqlsrv' => sprintf("JSON_VALUE(%s, '$.legacyBranchId')", $column),
            default => sprintf("json_unquote(json_extract(%s, '$.legacyBranchId'))", $column),
        };
    }

    private function importedPayloadStringSelect(string $column, string $field): string
    {
        return match ($this->connection()->getDriverName()) {
            'pgsql' => sprintf("jsonb_extract_path_text(%s, '%s')", $column, $field),
            'sqlite' => sprintf("json_extract(%s, '$.%s')", $column, $field),
            'sqlsrv' => sprintf("JSON_VALUE(%s, '$.%s')", $column, $field),
            default => sprintf("json_unquote(json_extract(%s, '$.%s'))", $column, $field),
        };
    }

    private function importedPayloadBoolSelect(string $column, string $field): string
    {
        return $this->importedPayloadStringSelect($column, $field);
    }

    private function importedPayloadObjectSelect(string $column, string $field): string
    {
        return match ($this->connection()->getDriverName()) {
            'pgsql' => sprintf("jsonb_extract_path(%s, '%s')::text", $column, $field),
            'sqlite' => sprintf("json_extract(%s, '$.%s')", $column, $field),
            'sqlsrv' => sprintf("JSON_QUERY(%s, '$.%s')", $column, $field),
            default => sprintf("json_extract(%s, '$.%s')", $column, $field),
        };
    }

    /**
     * @param  list<string>  $branchIds
     */
    private function whereImportedLegacyBranchIdIn(
        QueryBuilder $query,
        array $branchIds,
        string $column,
    ): QueryBuilder {
        $select = $this->importedLegacyBranchIdSelect($column);
        $placeholders = implode(', ', array_fill(0, count($branchIds), '?'));

        return $query->whereRaw(sprintf('%s in (%s)', $select, $placeholders), $branchIds);
    }

    private function uuidToBytes(string $uuid): string
    {
        $hex = str_replace('-', '', strtolower($uuid));

        return hex2bin($hex) ?: throw new \InvalidArgumentException(sprintf('Invalid UUID namespace [%s].', $uuid));
    }

    private function bytesToUuid(string $hex): string
    {
        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
