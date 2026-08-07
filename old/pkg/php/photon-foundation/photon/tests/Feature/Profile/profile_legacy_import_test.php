<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\Profile\Events\ProfileAuditImported;
use Init\Photon\Profile\Events\ProfileBranchImported;
use Init\Photon\Profile\Events\ProfileSnapshotImported;
use Init\Photon\Profile\Rebuild\ProfileProjectionRebuildDefinition;
use Init\Photon\Profile\Releases\ProfileReleasePreviewDriver;
use Init\Photon\Profile\Releases\ProfileReleasePublishDriver;
use Init\Photon\Profile\Views\ProfileRevisionView;
use Init\Photon\Profile\Views\ProfileView;
use Init\Photon\Profiles\Data\WebsiteProfileWorkspace;
use Init\Photon\Profiles\Exceptions\ProfileBranchDirectWritesForbiddenException;
use Init\Photon\Profiles\Exceptions\ProfileRevisionReadonlyException;
use Init\Photon\Profiles\Models\WebsiteProfile;
use Init\Photon\Profiles\Models\WebsiteProfileBranch;
use Init\Photon\Profiles\Models\WebsiteProfileRevision;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\ProjectionWriteForbiddenException;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;
use Init\Photon\VersionedState\Releases\ReleasePublisher;
use Init\Photon\VersionedState\Releases\ReleaseView;
use Symfony\Component\Console\Output\BufferedOutput;

beforeEach(function (): void {
    Artisan::call('migrate:fresh', ['--force' => true]);
});

function seedLegacyProfile(array $overrides = []): string
{
    $profileId = $overrides['id'] ?? (string) Str::uuid7();

    DB::table('photon_profiles')->insert([
        'id' => $profileId,
        'key' => $overrides['key'] ?? 'aurora',
        'name' => $overrides['name'] ?? 'Aurora',
        'status' => $overrides['status'] ?? 'active',
        'active_branch' => $overrides['active_branch'] ?? 'main',
        'main_branch_locked' => $overrides['main_branch_locked'] ?? false,
        'source' => json_encode($overrides['source'] ?? ['type' => 'preset', 'sourceId' => 'starter'], JSON_THROW_ON_ERROR),
        'meta' => json_encode($overrides['meta'] ?? ['region' => 'kz'], JSON_THROW_ON_ERROR),
        'created_at' => $overrides['created_at'] ?? '2026-05-10 09:00:00',
        'updated_at' => $overrides['updated_at'] ?? '2026-05-10 09:00:00',
    ]);

    return $profileId;
}

/**
 * @param  array<string, mixed>  $overrides
 * @param  array<string, mixed>  $tree
 */
function seedLegacyRevision(string $profileId, array $tree, array $overrides = []): string
{
    $revisionId = $overrides['id'] ?? (string) Str::uuid7();

    DB::table('photon_profile_revisions')->insert([
        'id' => $revisionId,
        'profile_id' => $profileId,
        'branch_name' => $overrides['branch_name'] ?? 'main',
        'parents' => json_encode($overrides['parents'] ?? [], JSON_THROW_ON_ERROR),
        'message' => $overrides['message'] ?? 'Profile update',
        'actor' => json_encode($overrides['actor'] ?? ['id' => 'u1', 'type' => 'user', 'label' => 'Ada'], JSON_THROW_ON_ERROR),
        'change_summary' => json_encode($overrides['change_summary'] ?? ['updated' => ['hero']], JSON_THROW_ON_ERROR),
        'tree_hash' => $overrides['tree_hash'] ?? 'legacy-hash',
        'tree' => json_encode($tree, JSON_THROW_ON_ERROR),
        'created_at' => $overrides['created_at'] ?? '2026-05-10 10:00:00',
        'updated_at' => $overrides['updated_at'] ?? ($overrides['created_at'] ?? '2026-05-10 10:00:00'),
    ]);

    return $revisionId;
}

/**
 * @param  array<string, mixed>  $overrides
 */
function seedLegacyBranch(string $profileId, string $name, string $headRevisionId, array $overrides = []): string
{
    $branchId = $overrides['id'] ?? (string) Str::uuid7();

    DB::table('photon_profile_branches')->insert([
        'id' => $branchId,
        'profile_id' => $profileId,
        'name' => $name,
        'head_revision_id' => $headRevisionId,
        'created_from_revision_id' => $overrides['created_from_revision_id'] ?? $headRevisionId,
        'is_main' => $overrides['is_main'] ?? false,
        'is_locked' => $overrides['is_locked'] ?? false,
        'direct_write_policy' => $overrides['direct_write_policy'] ?? 'allowed',
        'created_by' => json_encode($overrides['created_by'] ?? ['id' => 'u1', 'type' => 'user', 'label' => 'Ada'], JSON_THROW_ON_ERROR),
        'meta' => json_encode($overrides['meta'] ?? ['kind' => 'legacy'], JSON_THROW_ON_ERROR),
        'created_at' => $overrides['created_at'] ?? '2026-05-10 11:00:00',
        'updated_at' => $overrides['updated_at'] ?? ($overrides['created_at'] ?? '2026-05-10 11:00:00'),
    ]);

    return $branchId;
}

function seedProjectionOnlyProfile(array $overrides = []): string
{
    $profileId = $overrides['id'] ?? (string) Str::uuid7();
    $revisionId = $overrides['revision_id'] ?? (string) Str::uuid7();
    $tree = $overrides['tree'] ?? ['pages' => ['home' => ['document' => ['name' => 'Home']]]];
    $treeHash = $overrides['tree_hash'] ?? hash('sha256', json_encode($tree, JSON_THROW_ON_ERROR));
    $recordedAt = $overrides['recorded_at'] ?? '2026-05-11 10:00:00';
    $now = $overrides['created_at'] ?? '2026-05-11 10:00:00';

    DB::table('photon_profile_revision_views')->insert([
        'id' => $revisionId,
        'profile_id' => $profileId,
        'branch_name' => 'main',
        'parents' => json_encode([], JSON_THROW_ON_ERROR),
        'message' => 'Projection seed',
        'actor' => json_encode(['id' => 'seed:photon', 'type' => 'system', 'label' => 'Photon Seeder'], JSON_THROW_ON_ERROR),
        'change_summary' => json_encode([], JSON_THROW_ON_ERROR),
        'tree_hash' => $treeHash,
        'tree' => json_encode($tree, JSON_THROW_ON_ERROR),
        'recorded_at' => $recordedAt,
        'imported_at' => $recordedAt,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('photon_profile_views')->insert([
        'id' => $profileId,
        'key' => $overrides['key'] ?? 'projection-only',
        'name' => $overrides['name'] ?? 'Projection Only',
        'status' => 'active',
        'active_branch' => 'main',
        'main_branch_locked' => false,
        'source' => json_encode(['type' => 'blank'], JSON_THROW_ON_ERROR),
        'meta' => json_encode([], JSON_THROW_ON_ERROR),
        'latest_revision_id' => $revisionId,
        'latest_branch_name' => 'main',
        'latest_tree' => json_encode($tree, JSON_THROW_ON_ERROR),
        'latest_tree_hash' => $treeHash,
        'latest_recorded_at' => $recordedAt,
        'latest_imported_at' => $recordedAt,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('photon_profile_branches')->insert([
        'id' => (string) Str::uuid7(),
        'profile_id' => $profileId,
        'name' => 'main',
        'head_revision_id' => $revisionId,
        'created_from_revision_id' => null,
        'is_main' => true,
        'is_locked' => false,
        'direct_write_policy' => 'allowed',
        'created_by' => json_encode(['id' => 'seed:photon', 'type' => 'system', 'label' => 'Photon Seeder'], JSON_THROW_ON_ERROR),
        'meta' => json_encode([], JSON_THROW_ON_ERROR),
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    return $profileId;
}

/**
 * @param  array<string, mixed>  $overrides
 */
function seedLegacyAudit(?string $profileId, string $event, array $overrides = []): string
{
    $auditId = $overrides['id'] ?? (string) Str::uuid7();

    DB::table('photon_profile_audits')->insert([
        'id' => $auditId,
        'profile_id' => $profileId,
        'event' => $event,
        'actor' => json_encode($overrides['actor'] ?? ['id' => 'u1', 'type' => 'user', 'label' => 'Ada'], JSON_THROW_ON_ERROR),
        'payload' => json_encode($overrides['payload'] ?? ['from' => 'legacy'], JSON_THROW_ON_ERROR),
        'created_at' => $overrides['created_at'] ?? '2026-05-10 12:00:00',
        'updated_at' => $overrides['updated_at'] ?? ($overrides['created_at'] ?? '2026-05-10 12:00:00'),
    ]);

    return $auditId;
}

/**
 * @param  array<string, mixed>  $parameters
 * @return array{code:int,output:string}
 */
function runLegacyProfileImport(array $parameters): array
{
    $output = new BufferedOutput;
    $code = app(Kernel::class)->call('profile:import-legacy', $parameters, $output);

    return [
        'code' => $code,
        'output' => $output->fetch(),
    ];
}

it('imports legacy profile revisions into ProfileSnapshotImported events and projections', function (): void {
    $profileId = seedLegacyProfile();
    $olderRevisionId = seedLegacyRevision($profileId, [
        'seo' => ['title' => 'Older'],
        'pages' => [
            'home' => [
                'document' => ['name' => 'Home'],
            ],
        ],
    ], [
        'created_at' => '2026-05-10 10:00:00',
        'message' => 'Initial import candidate',
        'parents' => [],
        'change_summary' => ['created' => true],
    ]);
    $newerRevisionId = seedLegacyRevision($profileId, [
        'site' => ['settings' => ['locale' => 'en']],
        'pages' => [
            'home' => [
                'document' => ['name' => 'Homepage'],
            ],
        ],
    ], [
        'created_at' => '2026-05-10 10:05:00',
        'parents' => [$olderRevisionId],
        'message' => 'Hero update',
        'change_summary' => ['updated' => ['heroTitle']],
    ]);

    expect(runLegacyProfileImport(['--revisions' => true])['code'])->toBe(0);

    $rows = DB::table(EventStore::TABLE)
        ->where('aggregate_type', Profile::TYPE)
        ->where('aggregate_id', $profileId)
        ->orderBy('recorded_at')
        ->get();

    expect($rows)->toHaveCount(2)
        ->and((int) $rows[0]->aggregate_version)->toBe(0)
        ->and((int) $rows[1]->aggregate_version)->toBe(0)
        ->and((string) $rows[0]->event_type)->toBe(ProfileSnapshotImported::class)
        ->and((string) $rows[0]->recorded_at)->toStartWith('2026-05-10 10:00:00')
        ->and((string) $rows[1]->recorded_at)->toStartWith('2026-05-10 10:05:00');

    /** @var array<string, mixed> $metadata */
    $metadata = json_decode((string) $rows[1]->metadata, true, flags: JSON_THROW_ON_ERROR);
    /** @var array<string, mixed> $payload */
    $payload = json_decode((string) $rows[1]->payload, true, flags: JSON_THROW_ON_ERROR);

    expect($metadata)->toMatchArray([
        'legacy_source' => 'profile_revisions',
        'original_record_id' => $newerRevisionId,
        'is_legacy' => true,
        'actor' => 'migration:profile-revisions',
    ])
        ->and($metadata['imported_at'] ?? null)->not->toBeNull()
        ->and($payload)->toMatchArray([
            'profileId' => $profileId,
            'legacyRevisionId' => $newerRevisionId,
            'branchName' => 'main',
            'message' => 'Hero update',
            'parents' => [$olderRevisionId],
            'profile' => [
                'key' => 'aurora',
                'name' => 'Aurora',
                'status' => 'active',
                'active_branch' => 'main',
                'main_branch_locked' => false,
                'source' => ['type' => 'preset', 'sourceId' => 'starter'],
                'meta' => ['region' => 'kz'],
            ],
        ]);

    $profile = ProfileView::query()->findOrFail($profileId);
    $history = ProfileRevisionView::query()
        ->where('profile_id', $profileId)
        ->where('branch_name', 'main')
        ->orderByDesc('recorded_at')
        ->orderByDesc('id')
        ->get();

    expect($profile->latest_revision_id)->toBe($newerRevisionId)
        ->and($profile->latest_branch_name)->toBe('main')
        ->and($profile->latest_tree)->toMatchArray([
            'pages' => [
                'home' => [
                    'document' => ['name' => 'Homepage'],
                ],
            ],
            'site' => ['settings' => ['locale' => 'en']],
            'seo' => [],
            'settings' => [],
            'meta' => [],
        ])
        ->and($history->pluck('id')->all())->toBe([$newerRevisionId, $olderRevisionId]);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $events = iterator_to_array($store->loadStream(Profile::TYPE, $profileId), false);
    $aggregate = Profile::reconstitute($events);

    expect($events)->toHaveCount(2)
        ->and($events[0])->toBeInstanceOf(ProfileSnapshotImported::class)
        ->and($aggregate->latestRevisionId())->toBe($newerRevisionId)
        ->and($aggregate->latestBranchName())->toBe('main')
        ->and($aggregate->exists())->toBeTrue();
});

it('skips already imported legacy revisions on rerun', function (): void {
    $profileId = seedLegacyProfile([
        'key' => 'aurora-rerun',
        'name' => 'Aurora Rerun',
    ]);
    seedLegacyRevision($profileId, ['pages' => ['home' => ['document' => ['name' => 'Home']]]]);

    expect(runLegacyProfileImport(['--revisions' => true])['code'])->toBe(0);
    expect(runLegacyProfileImport(['--revisions' => true])['code'])->toBe(0);

    expect(DB::table(EventStore::TABLE)->where('aggregate_type', Profile::TYPE)->where('aggregate_id', $profileId)->count())->toBe(1)
        ->and(ProfileRevisionView::query()->where('profile_id', $profileId)->count())->toBe(1);
});

it('imports legacy profile audits into ProfileAuditImported events', function (): void {
    $profileId = seedLegacyProfile([
        'key' => 'aurora-audits',
        'name' => 'Aurora Audits',
    ]);
    seedLegacyRevision($profileId, ['pages' => ['home' => ['document' => ['name' => 'Home']]]]);
    $auditId = seedLegacyAudit($profileId, 'profile.branch.locked', [
        'payload' => ['branch' => 'main', 'locked' => true],
        'created_at' => '2026-05-10 12:05:00',
    ]);

    expect(runLegacyProfileImport(['--audit-and-swap' => true])['code'])->toBe(0);

    $row = DB::table(EventStore::TABLE)
        ->where('event_type', ProfileAuditImported::class)
        ->where('aggregate_id', $profileId)
        ->first();

    expect($row)->not->toBeNull()
        ->and((int) $row->aggregate_version)->toBe(0)
        ->and(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
            ->where('projection_type', ProfileProjectionRebuildDefinition::TYPE)
            ->value('live_target'))->toBe(ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET);

    /** @var array<string, mixed> $payload */
    $payload = json_decode((string) $row->payload, true, flags: JSON_THROW_ON_ERROR);
    /** @var array<string, mixed> $metadata */
    $metadata = json_decode((string) $row->metadata, true, flags: JSON_THROW_ON_ERROR);

    expect($payload)->toMatchArray([
        'profileId' => $profileId,
        'legacyAuditId' => $auditId,
        'eventName' => 'profile.branch.locked',
        'payload' => ['branch' => 'main', 'locked' => true],
    ])->and($metadata)->toMatchArray([
        'legacy_source' => 'profile_audits',
        'original_record_id' => $auditId,
        'is_legacy' => true,
        'actor' => 'migration:profile-audits',
    ]);

    $events = iterator_to_array(app(EventStore::class)->loadStream(Profile::TYPE, $profileId), false);

    expect(array_filter($events, static fn (object $event): bool => $event instanceof ProfileAuditImported))
        ->toHaveCount(1)
        ->and(Profile::reconstitute($events)->exists())->toBeTrue();
});

it('refuses audit-and-swap after the live target already flipped', function (): void {
    $profileId = seedLegacyProfile([
        'key' => 'aurora-audits-rerun',
        'name' => 'Aurora Audits Rerun',
    ]);
    seedLegacyRevision($profileId, ['pages' => ['home' => ['document' => ['name' => 'Home']]]]);
    seedLegacyBranch($profileId, 'main', DB::table('photon_profile_revisions')->where('profile_id', $profileId)->value('id'), [
        'is_main' => true,
    ]);
    seedLegacyAudit($profileId, 'profile.created');

    expect(runLegacyProfileImport(['--audit-and-swap' => true])['code'])->toBe(0);
    expect(runLegacyProfileImport(['--audit-and-swap' => true])['code'])->toBe(1);

    expect(DB::table(EventStore::TABLE)->where('event_type', ProfileAuditImported::class)->count())->toBe(1)
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileSnapshotImported::class)->count())->toBe(1)
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileBranchImported::class)->count())->toBe(1);
});

it('refuses audit-and-swap before legacy branch scan when only projection-backed profile state exists', function (): void {
    seedProjectionOnlyProfile();

    $result = runLegacyProfileImport(['--audit-and-swap' => true]);

    expect($result['code'])->toBe(1)
        ->and($result['output'])->toContain('projection-backed profile state already exists without legacy profile source rows')
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileSnapshotImported::class)->count())->toBe(0)
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileBranchImported::class)->count())->toBe(0);
});

it('fails audit-and-swap when a legacy audit row is orphaned', function (): void {
    $profileId = seedLegacyProfile([
        'key' => 'aurora-bad-audit',
        'name' => 'Aurora Bad Audit',
    ]);
    seedLegacyRevision($profileId, ['pages' => ['home' => ['document' => ['name' => 'Home']]]]);
    seedLegacyAudit(null, 'profile.deleted', [
        'payload' => ['reason' => 'broken'],
    ]);

    $result = runLegacyProfileImport(['--audit-and-swap' => true]);

    expect($result['code'])->toBe(1)
        ->and($result['output'])->toContain('profile_id is required');

    expect(DB::table(EventStore::TABLE)->where('event_type', ProfileAuditImported::class)->count())->toBe(0)
        ->and(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
            ->where('projection_type', ProfileProjectionRebuildDefinition::TYPE)
            ->exists())->toBeFalse();
});

it('rejects direct writes to the legacy revision model', function (): void {
    $profileId = seedLegacyProfile([
        'key' => 'readonly',
        'name' => 'Readonly',
    ]);
    $revisionId = seedLegacyRevision($profileId, ['pages' => []], [
        'message' => 'Legacy baseline',
    ]);

    expect(fn () => WebsiteProfileRevision::query()->create([
        'profile_id' => $profileId,
        'branch_name' => 'main',
        'parents' => [],
        'message' => 'Should fail',
        'actor' => ['id' => 'system'],
        'change_summary' => [],
        'tree_hash' => 'hash',
        'tree' => ['pages' => []],
    ]))->toThrow(ProfileRevisionReadonlyException::class);

    expect(fn () => WebsiteProfileRevision::query()
        ->whereKey($revisionId)
        ->update(['message' => 'Still forbidden']))
        ->toThrow(ProfileRevisionReadonlyException::class);

    $revision = WebsiteProfileRevision::query()->findOrFail($revisionId);

    expect(fn () => $revision->forceFill(['message' => 'Forbidden'])->save())
        ->toThrow(ProfileRevisionReadonlyException::class);
});

it('rejects direct writes to the legacy profile model', function (): void {
    $profileId = seedLegacyProfile([
        'key' => 'readonly-profile',
        'name' => 'Readonly Profile',
    ]);

    expect(fn () => WebsiteProfile::query()->create([
        'key' => 'forbidden-profile',
        'name' => 'Forbidden Profile',
        'status' => 'draft',
        'active_branch' => 'main',
        'main_branch_locked' => false,
        'source' => ['type' => 'blank'],
        'meta' => [],
    ]))->toThrow(ProjectionWriteForbiddenException::class);

    expect(fn () => WebsiteProfile::query()
        ->whereKey($profileId)
        ->update(['name' => 'Still forbidden']))
        ->toThrow(ProjectionWriteForbiddenException::class);

    $profile = WebsiteProfile::query()->findOrFail($profileId);

    expect(fn () => $profile->forceFill(['name' => 'Forbidden'])->save())
        ->toThrow(ProjectionWriteForbiddenException::class);
});

it('leaves legacy profile revisions untouched during localized document migration', function (): void {
    $profileId = seedLegacyProfile([
        'key' => 'migration-regression',
        'name' => 'Migration Regression',
    ]);
    $revisionId = seedLegacyRevision($profileId, [
        'pages' => [
            'zeta' => ['document' => ['name' => 'Last']],
            'alpha' => ['document' => ['name' => 'First']],
        ],
        'meta' => ['b' => 2, 'a' => 1],
    ], [
        'tree_hash' => 'stale-hash',
    ]);

    $before = DB::table('photon_profile_revisions')->where('id', $revisionId)->first();

    $this->artisan('photon:migrate-localized-documents')
        ->expectsOutputToContain('Documents: 0. Revisions: 0.')
        ->assertSuccessful();

    $after = DB::table('photon_profile_revisions')->where('id', $revisionId)->first();

    expect($after)->not->toBeNull()
        ->and((string) $after->tree_hash)->toBe('stale-hash')
        ->and((string) $after->tree)->toBe((string) $before->tree);
});

it('imports legacy profile branches into release-backed ProfileBranchImported events', function (): void {
    $profileId = seedLegacyProfile([
        'key' => 'aurora-branches',
        'name' => 'Aurora Branches',
        'status' => 'active',
        'active_branch' => 'main',
    ]);

    $publishedRevisionId = seedLegacyRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Published Home']]],
    ], [
        'branch_name' => 'main',
        'created_at' => '2026-05-10 10:00:00',
    ]);
    $draftRevisionId = seedLegacyRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Draft Home']]],
    ], [
        'branch_name' => 'experiment',
        'created_at' => '2026-05-10 10:10:00',
    ]);
    $archivedRevisionId = seedLegacyRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Archived Home']]],
    ], [
        'branch_name' => 'archive',
        'created_at' => '2026-05-10 10:20:00',
    ]);

    $publishedBranchId = seedLegacyBranch($profileId, 'main', $publishedRevisionId, [
        'is_main' => true,
        'created_at' => '2026-05-10 10:01:00',
        'updated_at' => '2026-05-10 10:02:00',
    ]);
    $draftBranchId = seedLegacyBranch($profileId, 'experiment', $draftRevisionId, [
        'created_from_revision_id' => $publishedRevisionId,
        'created_at' => '2026-05-10 10:11:00',
        'updated_at' => '2026-05-10 10:12:00',
    ]);
    $archivedBranchId = seedLegacyBranch($profileId, 'archive', $archivedRevisionId, [
        'created_from_revision_id' => $publishedRevisionId,
        'direct_write_policy' => 'forbidden',
        'created_at' => '2026-05-10 10:21:00',
        'updated_at' => '2026-05-10 10:22:00',
    ]);

    expect(runLegacyProfileImport(['--revisions' => true]))->toMatchArray(['code' => 0]);
    expect(runLegacyProfileImport(['--branches' => true]))->toMatchArray(['code' => 0]);

    $rows = DB::table(EventStore::TABLE)
        ->where('event_type', ProfileBranchImported::class)
        ->orderBy('recorded_at')
        ->get();

    expect($rows)->toHaveCount(3);

    $eventsByBranch = [];

    foreach ($rows as $row) {
        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) $row->payload, true, flags: JSON_THROW_ON_ERROR);
        /** @var array<string, mixed> $metadata */
        $metadata = json_decode((string) $row->metadata, true, flags: JSON_THROW_ON_ERROR);

        $eventsByBranch[(string) $payload['legacyBranchId']] = [
            'row' => $row,
            'payload' => $payload,
            'metadata' => $metadata,
        ];
    }

    expect(array_keys($eventsByBranch))->toBe([$publishedBranchId, $draftBranchId, $archivedBranchId])
        ->and((int) $eventsByBranch[$publishedBranchId]['row']->aggregate_version)->toBe(0)
        ->and((int) $eventsByBranch[$draftBranchId]['row']->aggregate_version)->toBe(0)
        ->and((int) $eventsByBranch[$archivedBranchId]['row']->aggregate_version)->toBe(0)
        ->and($eventsByBranch[$publishedBranchId]['metadata'])->toMatchArray([
            'legacy_source' => 'profile_branches',
            'original_record_id' => $publishedBranchId,
            'is_legacy' => true,
            'actor' => 'migration:profile-branches',
        ])
        ->and($eventsByBranch[$publishedBranchId]['payload'])->toMatchArray([
            'profileId' => $profileId,
            'branchName' => 'main',
            'branchState' => 'published',
            'headRevisionId' => $publishedRevisionId,
            'releaseId' => (string) $eventsByBranch[$publishedBranchId]['row']->release_id,
        ])
        ->and($eventsByBranch[$draftBranchId]['payload']['branchState'])->toBe('draft')
        ->and($eventsByBranch[$archivedBranchId]['payload']['branchState'])->toBe('archived');

    $publishedReleaseId = (string) $eventsByBranch[$publishedBranchId]['row']->release_id;
    $draftReleaseId = (string) $eventsByBranch[$draftBranchId]['row']->release_id;
    $archivedReleaseId = (string) $eventsByBranch[$archivedBranchId]['row']->release_id;

    expect(ReleaseView::query()->findOrFail($publishedReleaseId)->status)->toBe('published')
        ->and(ReleaseView::query()->findOrFail($draftReleaseId)->status)->toBe('draft')
        ->and(ReleaseView::query()->findOrFail($archivedReleaseId)->status)->toBe('cancelled');

    expect(DB::table('photon_profile_release_previews')->where('release_id', $draftReleaseId)->count())->toBe(1)
        ->and(DB::table('photon_profile_release_previews')->where('release_id', $publishedReleaseId)->count())->toBe(0)
        ->and(DB::table('photon_profile_release_previews')->where('release_id', $archivedReleaseId)->count())->toBe(0)
        ->and(DB::table('release_contents')->where('release_id', $draftReleaseId)->count())->toBe(1)
        ->and(DB::table('release_contents')->where('release_id', $publishedReleaseId)->count())->toBe(0);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $releaseEvents = iterator_to_array($store->loadByRelease($draftReleaseId), false);

    expect($releaseEvents)->toHaveCount(1)
        ->and($releaseEvents[0])->toBeInstanceOf(ProfileBranchImported::class)
        ->and($releaseEvents[0]->branchState)->toBe(ProfileBranchImported::STATE_DRAFT);
});

it('publishes imported draft branches through the shared release publisher', function (): void {
    $profileId = seedLegacyProfile([
        'key' => 'aurora-release-publish',
        'name' => 'Aurora Release Publish',
        'status' => 'draft',
        'active_branch' => 'main',
    ]);
    $mainRevisionId = seedLegacyRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Live Home']]],
    ], [
        'branch_name' => 'main',
        'created_at' => '2026-05-10 10:00:00',
    ]);
    $draftRevisionId = seedLegacyRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Imported Branch Home']]],
    ], [
        'branch_name' => 'experiment',
        'created_at' => '2026-05-10 10:05:00',
    ]);

    seedLegacyBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
        'created_at' => '2026-05-10 10:01:00',
    ]);
    $draftBranchId = seedLegacyBranch($profileId, 'experiment', $draftRevisionId, [
        'created_from_revision_id' => $mainRevisionId,
        'created_at' => '2026-05-10 10:06:00',
        'updated_at' => '2026-05-10 10:07:00',
    ]);

    expect(runLegacyProfileImport(['--revisions' => true]))->toMatchArray(['code' => 0]);
    expect(runLegacyProfileImport(['--branches' => true]))->toMatchArray(['code' => 0]);

    $draftRelease = collect(DB::table(EventStore::TABLE)
        ->where('event_type', ProfileBranchImported::class)
        ->get(['release_id', 'payload']))
        ->map(function (object $row): array {
            /** @var array<string, mixed> $payload */
            $payload = json_decode((string) $row->payload, true, flags: JSON_THROW_ON_ERROR);

            return [
                'release_id' => (string) $row->release_id,
                'legacy_branch_id' => (string) ($payload['legacyBranchId'] ?? ''),
            ];
        })
        ->firstWhere('legacy_branch_id', $draftBranchId);

    $releaseId = is_array($draftRelease) ? ($draftRelease['release_id'] ?? null) : null;

    expect($releaseId)->toBeString();
    expect($releaseId)->not->toBe('');

    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            return 'tests:release-publisher';
        }
    });

    $manifest = app(ReleasePublisher::class)->publish($releaseId);
    $profile = ProfileView::query()->findOrFail($profileId);
    $registration = app(DraftAwareProjectionRegistry::class)->for(Profile::TYPE);

    expect($manifest->entries())->toHaveCount(1)
        ->and($manifest->entries()[0]->summary['branch_name'] ?? null)->toBe('experiment')
        ->and(ReleaseView::query()->findOrFail($releaseId)->status)->toBe('published')
        ->and($profile->active_branch)->toBe('experiment')
        ->and($profile->latest_revision_id)->toBe($draftRevisionId)
        ->and($profile->latest_tree['pages']['home']['document']['name'] ?? null)->toBe('Imported Branch Home')
        ->and(DB::table('photon_profile_release_previews')->where('release_id', $releaseId)->count())->toBe(0)
        ->and(DB::table('release_contents')->where('release_id', $releaseId)->count())->toBe(0)
        ->and($registration?->releasePreview?->driverClass)->toBe(ProfileReleasePreviewDriver::class)
        ->and($registration?->releasePublishDriver)->toBe(ProfileReleasePublishDriver::class);
});

it('skips already imported legacy branches on rerun', function (): void {
    $profileId = seedLegacyProfile([
        'key' => 'aurora-branch-rerun',
        'name' => 'Aurora Branch Rerun',
        'status' => 'draft',
        'active_branch' => 'main',
    ]);
    $revisionId = seedLegacyRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Branch Home']]],
    ]);
    seedLegacyBranch($profileId, 'experiment', $revisionId, [
        'created_at' => '2026-05-10 10:30:00',
    ]);

    expect(runLegacyProfileImport(['--revisions' => true]))->toMatchArray(['code' => 0]);
    expect(runLegacyProfileImport(['--branches' => true]))->toMatchArray(['code' => 0]);
    expect(runLegacyProfileImport(['--branches' => true]))->toMatchArray(['code' => 0]);

    expect(DB::table(EventStore::TABLE)->where('event_type', ProfileBranchImported::class)->count())->toBe(1)
        ->and(ReleaseView::query()->count())->toBe(1)
        ->and(DB::table('photon_profile_release_previews')->count())->toBe(1);
});

it('fails branch import when a legacy branch head revision is missing', function (): void {
    $profileId = seedLegacyProfile([
        'key' => 'aurora-orphan-branch',
        'name' => 'Aurora Orphan Branch',
    ]);
    $branchId = seedLegacyBranch($profileId, 'broken', (string) Str::uuid7(), [
        'created_at' => '2026-05-10 10:40:00',
    ]);

    $this->artisan('profile:import-legacy', ['--branches' => true])
        ->expectsOutputToContain($branchId)
        ->assertFailed();

    expect(DB::table(EventStore::TABLE)->where('event_type', ProfileBranchImported::class)->count())->toBe(0)
        ->and(ReleaseView::query()->count())->toBe(0);
});

it('rejects direct writes to legacy profile branches and main-branch manager mutation paths when policy is forbidden', function (): void {
    $profileId = seedLegacyProfile([
        'key' => 'aurora-branch-readonly',
        'name' => 'Aurora Branch Readonly',
    ]);
    $revisionId = seedLegacyRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Readonly']]],
    ]);
    $branchId = seedLegacyBranch($profileId, 'main', $revisionId, [
        'is_main' => true,
        'direct_write_policy' => 'forbidden',
    ]);
    seedLegacyBranch($profileId, 'draft', $revisionId, [
        'created_from_revision_id' => $revisionId,
    ]);

    expect(fn () => WebsiteProfileBranch::query()->create([
        'profile_id' => $profileId,
        'name' => 'forbidden',
        'head_revision_id' => $revisionId,
        'created_from_revision_id' => $revisionId,
    ]))->toThrow(ProfileBranchDirectWritesForbiddenException::class);

    expect(fn () => WebsiteProfileBranch::query()
        ->whereKey($branchId)
        ->update(['name' => 'still-forbidden']))
        ->toThrow(ProfileBranchDirectWritesForbiddenException::class);

    $branch = WebsiteProfileBranch::query()->findOrFail($branchId);

    expect(fn () => $branch->forceFill(['name' => 'forbidden-save'])->save())
        ->toThrow(ProfileBranchDirectWritesForbiddenException::class);

    expect(runLegacyProfileImport(['--revisions' => true]))->toMatchArray(['code' => 0]);
    expect(runLegacyProfileImport(['--branches' => true]))->toMatchArray(['code' => 0]);

    $manager = app(WebsiteProfileManager::class);
    $dashboard = $manager->workspaceDashboard(new WebsiteProfileWorkspace($profileId, 'main'));

    expect($dashboard['branch']['directWritePolicy'] ?? null)->toBe('forbidden')
        ->and($dashboard['capabilities']['canCommit'] ?? null)->toBeFalse()
        ->and($dashboard['capabilities']['canEditMain'] ?? null)->toBeFalse();

    expect(fn () => $manager->commitWorkspace(
        new WebsiteProfileWorkspace($profileId, 'main'),
        ['pages' => []],
    ))->toThrow(ProfileBranchDirectWritesForbiddenException::class);
    expect(fn () => $manager->mergeBranches(
        $profileId,
        'draft',
        'main',
        'manual',
        expectedSourceHeadRevisionId: $revisionId,
        expectedTargetHeadRevisionId: $revisionId,
    ))
        ->toThrow(ProfileBranchDirectWritesForbiddenException::class);
    expect(fn () => $manager->lockMainBranch($profileId, true))
        ->toThrow(ProfileBranchDirectWritesForbiddenException::class);
});
