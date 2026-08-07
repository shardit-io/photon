<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Profile\Aggregates\Profile as ProfileAggregate;
use Init\Photon\Profile\Branches\DbImportedProfileBranchReader;
use Init\Photon\Profile\Branches\DbProfileBranchProjectionStore;
use Init\Photon\Profile\Branches\ImportedProfileBranchReader;
use Init\Photon\Profile\Branches\ProfileBranchProjectionReader;
use Init\Photon\Profile\Branches\ProfileBranchProjectionWriter;
use Init\Photon\Profile\Branches\ReadOnlyProfileBranchProjectionReader;
use Init\Photon\Profile\Events\ProfileBranchCreated;
use Init\Photon\Profile\Events\ProfileBranchImported;
use Init\Photon\Profile\Events\ProfileCreated;
use Init\Photon\Profile\Projectors\ProfileProjector;
use Init\Photon\Profiles\Data\WebsiteProfileSource;
use Init\Photon\Profiles\Data\WebsiteProfileWorkspace;
use Init\Photon\Profiles\Exceptions\ProfileBranchDirectWritesForbiddenException;
use Init\Photon\Profiles\Exceptions\ProfileWorkspaceNotFoundException;
use Init\Photon\Profiles\Models\WebsiteProfileBranch;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorDispatchContext;
use Init\Photon\Workspace\Exceptions\PhotonWorkspaceReadonlyException;
use Init\Photon\Workspace\PhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceVersioningBridge;

it('projects branch writes through the explicit projection store and keeps legacy branch writes forbidden', function (): void {
    $importedReader = app(ImportedProfileBranchReader::class);
    $reader = app(ProfileBranchProjectionReader::class);
    $writer = app(ProfileBranchProjectionWriter::class);
    $manager = app(WebsiteProfileManager::class);
    $projector = app(ProfileProjector::class);

    expect($importedReader)->toBeInstanceOf(DbImportedProfileBranchReader::class);
    expect($reader)->toBeInstanceOf(ReadOnlyProfileBranchProjectionReader::class)
        ->not->toBeInstanceOf(ProfileBranchProjectionWriter::class)
        ->and(method_exists($reader, 'updateMainBranchLock'))->toBeFalse()
        ->and(is_callable([$reader, 'updateMainBranchLock']))->toBeFalse();
    expect($writer)->toBeInstanceOf(DbProfileBranchProjectionStore::class);
    expect(projectionBoundaryConstructorTypes($manager))
        ->toContain(ProfileBranchProjectionReader::class)
        ->not->toContain(ImportedProfileBranchReader::class);
    expect(projectionBoundaryConstructorTypes($projector))
        ->toContain(ProfileBranchProjectionWriter::class)
        ->not->toContain(ImportedProfileBranchReader::class);

    $created = $manager->createProfile(
        'Projection Boundary',
        WebsiteProfileSource::fromArray(['type' => 'blank']),
        actor: ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        tree: profileBranchBoundaryTree('Initial Hero'),
    );

    $profileId = (string) $created['profile']['id'];
    $mainRevisionId = (string) $created['revision']['id'];

    expect($reader->branch($profileId, 'main'))
        ->not->toBeNull()
        ->and($reader->headRevisionId($profileId, 'main'))->toBe($mainRevisionId)
        ->and($reader->exists($profileId, 'main'))->toBeTrue();

    $branch = $manager->createBranch(
        $profileId,
        'draft',
        $mainRevisionId,
        ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
    );

    $workspace = $manager->commitWorkspace(
        new WebsiteProfileWorkspace($profileId, 'draft'),
        profileBranchBoundaryTree('Draft Hero'),
        ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        'Draft update',
        ['updated' => ['hero']],
        (string) $branch['headRevisionId'],
    );

    expect($reader->headRevisionId($profileId, 'draft'))
        ->toBe((string) $workspace['branch']['headRevisionId'])
        ->and($workspace['branch']['name'])->toBe('draft')
        ->and($workspace['snapshot']['pages']['page:home']['document']['locales']['en']['blocks'][0]['props']['title'] ?? null)
        ->toBe('Draft Hero');

    $forbiddenBranchPayload = static fn (string $name): array => [
        'profile_id' => $profileId,
        'name' => $name,
        'head_revision_id' => $mainRevisionId,
        'created_from_revision_id' => $mainRevisionId,
        'is_main' => false,
        'is_locked' => false,
        'direct_write_policy' => 'allowed',
    ];
    $persistedDraftBranch = WebsiteProfileBranch::query()
        ->where('profile_id', $profileId)
        ->where('name', 'draft')
        ->first();

    expect($persistedDraftBranch)->toBeInstanceOf(WebsiteProfileBranch::class);

    $modelMutators = [
        'save' => static fn (): mixed => tap(
            new WebsiteProfileBranch($forbiddenBranchPayload('forbidden-save')),
            static fn (WebsiteProfileBranch $branch): bool => $branch->save(),
        ),
        'forceSave' => static fn (): mixed => tap(
            new WebsiteProfileBranch($forbiddenBranchPayload('forbidden-force-save')),
            static fn (WebsiteProfileBranch $branch): bool => $branch->forceSave(),
        ),
        'delete' => static fn (): mixed => $persistedDraftBranch->delete(),
        'forceDelete' => static fn (): mixed => $persistedDraftBranch->forceDelete(),
    ];

    foreach ($modelMutators as $operation => $mutator) {
        expect($mutator, $operation)->toThrow(ProfileBranchDirectWritesForbiddenException::class);
    }

    $queryBuilderMutators = [
        'create' => static fn (): mixed => WebsiteProfileBranch::query()->create($forbiddenBranchPayload('forbidden-create')),
        'forceCreate' => static fn (): mixed => WebsiteProfileBranch::query()->forceCreate($forbiddenBranchPayload('forbidden-force-create')),
        'firstOrCreate' => static fn (): mixed => WebsiteProfileBranch::query()->firstOrCreate(
            ['profile_id' => $profileId, 'name' => 'forbidden-first-or-create'],
            $forbiddenBranchPayload('forbidden-first-or-create'),
        ),
        'updateOrCreate' => static fn (): mixed => WebsiteProfileBranch::query()->updateOrCreate(
            ['profile_id' => $profileId, 'name' => 'forbidden-update-or-create'],
            $forbiddenBranchPayload('forbidden-update-or-create'),
        ),
        'insert' => static fn (): mixed => WebsiteProfileBranch::query()->insert($forbiddenBranchPayload('forbidden-insert')),
        'insertOrIgnore' => static fn (): mixed => WebsiteProfileBranch::query()->insertOrIgnore($forbiddenBranchPayload('forbidden-insert-or-ignore')),
        'insertGetId' => static fn (): mixed => WebsiteProfileBranch::query()->insertGetId($forbiddenBranchPayload('forbidden-insert-get-id')),
        'insertUsing' => static fn (): mixed => WebsiteProfileBranch::query()->insertUsing(
            ['profile_id'],
            DB::query()->selectRaw('?', [$profileId]),
        ),
        'insertOrIgnoreUsing' => static fn (): mixed => WebsiteProfileBranch::query()->insertOrIgnoreUsing(
            ['profile_id'],
            DB::query()->selectRaw('?', [$profileId]),
        ),
        'update' => static fn (): mixed => WebsiteProfileBranch::query()
            ->where('profile_id', $profileId)
            ->update(['is_locked' => true]),
        'updateFrom' => static fn (): mixed => WebsiteProfileBranch::query()
            ->where('profile_id', $profileId)
            ->updateFrom(['is_locked' => true]),
        'updateOrInsert' => static fn (): mixed => WebsiteProfileBranch::query()->updateOrInsert(
            ['profile_id' => $profileId, 'name' => 'forbidden-update-or-insert'],
            $forbiddenBranchPayload('forbidden-update-or-insert'),
        ),
        'upsert' => static fn (): mixed => WebsiteProfileBranch::query()->upsert(
            [$forbiddenBranchPayload('forbidden-upsert')],
            ['profile_id', 'name'],
            ['is_locked'],
        ),
        'increment' => static fn (): mixed => WebsiteProfileBranch::query()
            ->where('profile_id', $profileId)
            ->increment('is_locked'),
        'incrementEach' => static fn (): mixed => WebsiteProfileBranch::query()
            ->where('profile_id', $profileId)
            ->incrementEach(['is_locked' => 1]),
        'decrement' => static fn (): mixed => WebsiteProfileBranch::query()
            ->where('profile_id', $profileId)
            ->decrement('is_locked'),
        'decrementEach' => static fn (): mixed => WebsiteProfileBranch::query()
            ->where('profile_id', $profileId)
            ->decrementEach(['is_locked' => 1]),
        'delete' => static fn (): mixed => WebsiteProfileBranch::query()
            ->where('profile_id', $profileId)
            ->delete(),
        'truncate' => static fn (): mixed => WebsiteProfileBranch::query()->truncate(),
    ];

    foreach ($queryBuilderMutators as $operation => $mutator) {
        expect($mutator, $operation)->toThrow(ProfileBranchDirectWritesForbiddenException::class);
    }

    expect(WebsiteProfileBranch::query()->where('profile_id', $profileId)->count())->toBe(2);
});

it('projects branch upserts with one branch-table statement per event', function (): void {
    $projector = app(ProfileProjector::class);
    $profileId = (string) Str::uuid7();
    $mainRevisionId = (string) Str::uuid7();
    $draftRevisionId = (string) Str::uuid7();
    $legacyImportedRevisionId = (string) Str::uuid7();
    $legacyUpdatedRevisionId = (string) Str::uuid7();
    $actor = ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'];
    $source = WebsiteProfileSource::fromArray(['type' => 'blank'])->toArray();

    ['queries' => $profileCreatedQueries] = captureLoggedQueries(static function () use (
        $projector,
        $profileId,
        $mainRevisionId,
        $actor,
        $source,
    ): array {
        dispatchProfileProjectorEvent(
            $projector,
            new ProfileCreated(
                profileId: $profileId,
                key: 'projection-writer-proof',
                name: 'Projection Writer Proof',
                source: $source,
                meta: [],
                actor: $actor,
                revisionId: $mainRevisionId,
                tree: profileBranchBoundaryTree('Created via projector'),
                treeHash: 'tree-created',
                activate: false,
            ),
            $profileId,
            1,
            '2026-05-26 14:00:00.000000',
        );

        return ['event' => 'profile-created'];
    });

    ['queries' => $branchCreatedQueries] = captureLoggedQueries(static function () use (
        $projector,
        $profileId,
        $mainRevisionId,
        $actor,
    ): array {
        dispatchProfileProjectorEvent(
            $projector,
            new ProfileBranchCreated(
                profileId: $profileId,
                branchName: 'draft',
                fromRevisionId: $mainRevisionId,
                actor: $actor,
            ),
            $profileId,
            2,
            '2026-05-26 14:01:00.000000',
        );

        return ['event' => 'branch-created'];
    });

    ['queries' => $importedInsertQueries] = captureLoggedQueries(static function () use (
        $projector,
        $profileId,
        $draftRevisionId,
        $legacyImportedRevisionId,
        $actor,
    ): array {
        dispatchProfileProjectorEvent(
            $projector,
            new ProfileBranchImported(
                profileId: $profileId,
                legacyBranchId: (string) Str::uuid7(),
                releaseId: (string) Str::uuid7(),
                profile: [
                    'key' => 'projection-writer-proof',
                    'name' => 'Projection Writer Proof',
                    'status' => 'draft',
                    'active_branch' => 'main',
                    'main_branch_locked' => false,
                    'source' => ['type' => 'blank'],
                    'meta' => [],
                ],
                branchName: 'legacy-preview',
                branchState: ProfileBranchImported::STATE_DRAFT,
                headRevisionId: $legacyImportedRevisionId,
                createdFromRevisionId: $draftRevisionId,
                isMain: false,
                isLocked: true,
                directWritePolicy: 'deny',
                createdBy: $actor,
                meta: ['source' => 'legacy'],
                treeHash: 'legacy-preview-hash',
                tree: [],
                metadata: new EventMetadata(
                    importedAt: new DateTimeImmutable('2026-05-26 14:02:00.000000', new DateTimeZone('UTC')),
                    isLegacy: true,
                ),
            ),
            $profileId,
            3,
            '2026-05-26 14:02:00.000000',
        );

        return ['event' => 'branch-imported-insert'];
    });
    $legacyPreviewBranchAfterInsert = app(ProfileBranchProjectionReader::class)->branch($profileId, 'legacy-preview');

    ['queries' => $importedUpdateQueries] = captureLoggedQueries(static function () use (
        $projector,
        $profileId,
        $draftRevisionId,
        $legacyUpdatedRevisionId,
        $actor,
    ): array {
        dispatchProfileProjectorEvent(
            $projector,
            new ProfileBranchImported(
                profileId: $profileId,
                legacyBranchId: (string) Str::uuid7(),
                releaseId: (string) Str::uuid7(),
                profile: [
                    'key' => 'projection-writer-proof',
                    'name' => 'Projection Writer Proof',
                    'status' => 'draft',
                    'active_branch' => 'main',
                    'main_branch_locked' => false,
                    'source' => ['type' => 'blank'],
                    'meta' => [],
                ],
                branchName: 'legacy-preview',
                branchState: ProfileBranchImported::STATE_DRAFT,
                headRevisionId: $legacyUpdatedRevisionId,
                createdFromRevisionId: $draftRevisionId,
                isMain: false,
                isLocked: false,
                directWritePolicy: 'allow',
                createdBy: $actor,
                meta: ['source' => 'legacy'],
                treeHash: 'legacy-preview-hash-v2',
                tree: [],
                metadata: new EventMetadata(
                    importedAt: new DateTimeImmutable('2026-05-26 14:03:00.000000', new DateTimeZone('UTC')),
                    isLegacy: true,
                ),
            ),
            $profileId,
            4,
            '2026-05-26 14:03:00.000000',
        );

        return ['event' => 'branch-imported-update'];
    });

    expect(profileBranchTableQueries($profileCreatedQueries))
        ->toHaveCount(1)
        ->and(profileBranchTableQueries($profileCreatedQueries)[0]['query'])->toContain('insert')
        ->and(app(ProfileBranchProjectionReader::class)->branch($profileId, 'main')['head_revision_id'] ?? null)->toBe($mainRevisionId);

    expect(profileBranchTableQueries($branchCreatedQueries))
        ->toHaveCount(1)
        ->and(profileBranchTableQueries($branchCreatedQueries)[0]['query'])->toContain('insert')
        ->and(app(ProfileBranchProjectionReader::class)->branch($profileId, 'draft')['head_revision_id'] ?? null)->toBe($mainRevisionId);

    expect(profileBranchTableQueries($importedInsertQueries))
        ->toHaveCount(1)
        ->and(profileBranchTableQueries($importedInsertQueries)[0]['query'])->toContain('insert')
        ->and($legacyPreviewBranchAfterInsert)
        ->toMatchArray([
            'head_revision_id' => $legacyImportedRevisionId,
            'created_from_revision_id' => $draftRevisionId,
            'is_locked' => true,
            'direct_write_policy' => 'forbidden',
        ]);

    expect(profileBranchTableQueries($importedUpdateQueries))
        ->toHaveCount(1)
        ->and(profileBranchTableQueries($importedUpdateQueries)[0]['query'])->toContain('insert')
        ->and(app(ProfileBranchProjectionReader::class)->branch($profileId, 'legacy-preview'))
        ->toMatchArray([
            'head_revision_id' => $legacyUpdatedRevisionId,
            'created_from_revision_id' => $draftRevisionId,
            'is_locked' => false,
            'direct_write_policy' => 'allowed',
        ]);
});

it('keeps runtime branch reads projection-only when imported branch events exist', function (): void {
    $manager = app(WebsiteProfileManager::class);
    $created = $manager->createProfile(
        'Imported Branch Profile',
        WebsiteProfileSource::fromArray(['type' => 'blank']),
        actor: ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        tree: profileBranchBoundaryTree('Main Hero'),
    );

    $profileId = (string) $created['profile']['id'];
    $mainRevisionId = (string) $created['revision']['id'];
    $recordedAt = '2026-05-26 10:00:00.000000';

    insertImportedProfileBranchEvent(
        profileId: $profileId,
        aggregateVersion: 2,
        branchName: 'imported-only',
        headRevisionId: (string) Str::uuid7(),
        createdFromRevisionId: $mainRevisionId,
        isMain: false,
        isLocked: true,
        directWritePolicy: 'deny',
        recordedAt: $recordedAt,
    );

    insertImportedProfileBranchEvent(
        profileId: $profileId,
        aggregateVersion: 3,
        branchName: 'main',
        headRevisionId: (string) Str::uuid7(),
        createdFromRevisionId: $mainRevisionId,
        isMain: true,
        isLocked: true,
        directWritePolicy: 'deny',
        recordedAt: '2026-05-26 10:05:00.000000',
    );

    $dashboard = $manager->workspaceDashboard(new WebsiteProfileWorkspace($profileId, 'main'));
    $branchesByName = collect($dashboard['branches'])->keyBy('name');

    expect($branchesByName->keys()->all())
        ->toEqualCanonicalizing(['main'])
        ->and($branchesByName->get('main')['headRevisionId'])->toBe($mainRevisionId)
        ->and($branchesByName->get('main')['directWritePolicy'])->toBe('allowed')
        ->and($branchesByName->get('main')['isLocked'])->toBeFalse();
});

it('allows projected branch creation when only an imported event carries the branch name', function (): void {
    $reader = app(ProfileBranchProjectionReader::class);
    $manager = app(WebsiteProfileManager::class);
    $created = $manager->createProfile(
        'Imported Branch Guard',
        WebsiteProfileSource::fromArray(['type' => 'blank']),
        actor: ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        tree: profileBranchBoundaryTree('Main Hero'),
    );

    $profileId = (string) $created['profile']['id'];
    $mainRevisionId = (string) $created['revision']['id'];

    insertImportedProfileBranchEvent(
        profileId: $profileId,
        aggregateVersion: 2,
        branchName: 'legacy-only',
        headRevisionId: (string) Str::uuid7(),
        createdFromRevisionId: $mainRevisionId,
        isMain: false,
        isLocked: true,
        directWritePolicy: 'deny',
        recordedAt: '2026-05-26 11:00:00.000000',
    );

    expect($reader->exists($profileId, 'legacy-only'))->toBeFalse();
    $branch = $manager->createBranch(
        $profileId,
        'legacy-only',
        $mainRevisionId,
        ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
    );

    expect($reader->exists($profileId, 'legacy-only'))->toBeTrue()
        ->and($branch['name'] ?? null)->toBe('legacy-only');

    $dashboard = $manager->workspaceDashboard(new WebsiteProfileWorkspace($profileId, 'main'));
    $branchesByName = collect($dashboard['branches'])->keyBy('name');

    expect($branchesByName->get('legacy-only'))
        ->not->toBeNull()
        ->and($branchesByName->get('legacy-only')['directWritePolicy'])->toBe('allowed')
        ->and($branchesByName->get('legacy-only')['isLocked'])->toBeFalse();
});

it('rejects profile workspace mutations when the main-branch direct-write policy is forbidden', function (): void {
    $manager = app(WebsiteProfileManager::class);
    $bridge = app(PhotonWorkspaceVersioningBridge::class);
    $created = $manager->createProfile(
        'Policy Boundary Profile',
        WebsiteProfileSource::fromArray(['type' => 'blank']),
        actor: ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        tree: profileBranchBoundaryTree('Protected Main Hero'),
    );

    $profileId = (string) $created['profile']['id'];
    $mainRevisionId = (string) $created['revision']['id'];
    $draftBranch = $manager->createBranch(
        $profileId,
        'draft',
        $mainRevisionId,
        ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
    );

    DB::table('photon_profile_branches')
        ->where('profile_id', $profileId)
        ->where('name', 'main')
        ->update([
            'direct_write_policy' => 'forbidden',
            'updated_at' => '2026-05-26 11:30:00.000000',
        ]);

    $workspace = new WebsiteProfileWorkspace($profileId, 'main');
    $dashboard = $manager->workspaceDashboard($workspace);
    $photonWorkspace = new PhotonWorkspace(profileId: $profileId, branch: 'main');

    expect($dashboard['branch']['directWritePolicy'] ?? null)->toBe('forbidden')
        ->and($dashboard['branchPolicy']['directWritePolicy'] ?? null)->toBe('forbidden')
        ->and($dashboard['profile']['branchPolicies']['mainDirectWritePolicy'] ?? null)->toBe('forbidden')
        ->and($dashboard['capabilities']['canEdit'] ?? null)->toBeFalse()
        ->and($dashboard['capabilities']['canCommit'] ?? null)->toBeFalse()
        ->and($dashboard['capabilities']['canMerge'] ?? null)->toBeFalse()
        ->and($dashboard['capabilities']['canEditMain'] ?? null)->toBeFalse()
        ->and($dashboard['workspace']['readonly'] ?? null)->toBeFalse()
        ->and($bridge->describe($photonWorkspace)['capabilities']['canCommit'] ?? null)->toBeFalse();

    expect(fn () => $manager->commitWorkspace(
        $workspace,
        profileBranchBoundaryTree('Forbidden Main Hero'),
        ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        'Forbidden update',
        ['updated' => ['hero']],
        $mainRevisionId,
    ))->toThrow(ProfileBranchDirectWritesForbiddenException::class);

    expect(fn () => $manager->lockMainBranch(
        $profileId,
        true,
        ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
    ))->toThrow(ProfileBranchDirectWritesForbiddenException::class);

    expect(fn () => $manager->mergeBranches(
        $profileId,
        'draft',
        'main',
        'manual',
        actor: ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        expectedSourceHeadRevisionId: (string) ($draftBranch['headRevisionId'] ?? ''),
        expectedTargetHeadRevisionId: $mainRevisionId,
    ))->toThrow(ProfileBranchDirectWritesForbiddenException::class);

    $bridge->putValue(
        $photonWorkspace,
        'site-setting:design',
        ['accentColor' => '#ff5500'],
    );

    expect(fn () => $bridge->commitPendingSnapshot(
        $photonWorkspace,
        $mainRevisionId,
        ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        'Bridge update',
        ['updated' => ['site.settings.design']],
    ))->toThrow(PhotonWorkspaceReadonlyException::class);

    expect($manager->workspaceDashboard($workspace)['branch']['headRevisionId'] ?? null)->toBe($mainRevisionId);
});

it('fails closed when the projection reader exposes a malformed main-branch direct-write policy', function (): void {
    $manager = app(WebsiteProfileManager::class);
    $created = $manager->createProfile(
        'Malformed Projection Policy',
        WebsiteProfileSource::fromArray(['type' => 'blank']),
        actor: ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        tree: profileBranchBoundaryTree('Main Hero'),
    );

    $profileId = (string) $created['profile']['id'];
    $mainRevisionId = (string) $created['revision']['id'];
    $draftBranch = $manager->createBranch(
        $profileId,
        'draft',
        $mainRevisionId,
        ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
    );

    if (DB::connection()->getDriverName() === 'pgsql') {
        $constraint = DB::selectOne(<<<'SQL'
            SELECT pg_get_constraintdef(oid) AS definition
            FROM pg_constraint
            WHERE conname = 'photon_profile_branches_direct_write_policy_check'
              AND conrelid = 'photon_profile_branches'::regclass
        SQL);

        expect(strtolower((string) ($constraint->definition ?? '')))
            ->toContain('direct_write_policy')
            ->and(strtolower((string) ($constraint->definition ?? '')))->toContain("'allowed'")
            ->and(strtolower((string) ($constraint->definition ?? '')))->toContain("'forbidden'");
    }

    $manager = rebindWebsiteProfileManagerWithProjectionReader($profileId, 'read_only');
    $workspace = new WebsiteProfileWorkspace($profileId, 'main');
    $dashboard = $manager->workspaceDashboard($workspace);

    expect($dashboard['branch']['directWritePolicy'] ?? null)->toBe('forbidden')
        ->and($dashboard['branchPolicy']['directWritePolicy'] ?? null)->toBe('forbidden')
        ->and($dashboard['profile']['branchPolicies']['mainDirectWritePolicy'] ?? null)->toBe('forbidden')
        ->and($dashboard['capabilities']['canEdit'] ?? null)->toBeFalse()
        ->and($dashboard['capabilities']['canCommit'] ?? null)->toBeFalse()
        ->and($dashboard['capabilities']['canMerge'] ?? null)->toBeFalse()
        ->and($dashboard['capabilities']['canEditMain'] ?? null)->toBeFalse();

    expect(fn () => $manager->commitWorkspace(
        $workspace,
        profileBranchBoundaryTree('Malformed Policy Hero'),
        ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        'Malformed policy update',
        ['updated' => ['hero']],
        $mainRevisionId,
    ))->toThrow(ProfileBranchDirectWritesForbiddenException::class);

    expect(fn () => $manager->lockMainBranch(
        $profileId,
        true,
        ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
    ))->toThrow(ProfileBranchDirectWritesForbiddenException::class);

    expect(fn () => $manager->mergeBranches(
        $profileId,
        'draft',
        'main',
        'manual',
        actor: ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        expectedSourceHeadRevisionId: (string) ($draftBranch['headRevisionId'] ?? ''),
        expectedTargetHeadRevisionId: $mainRevisionId,
    ))->toThrow(ProfileBranchDirectWritesForbiddenException::class);
});

it('does not resolve legacy-only profiles through imported-only main-branch events', function (): void {
    $manager = app(WebsiteProfileManager::class);
    $profileId = (string) Str::uuid7();
    $mainRevisionId = (string) Str::uuid7();

    DB::table('photon_profiles')->insert([
        'id' => $profileId,
        'key' => 'imported-policy-profile',
        'name' => 'Imported Policy Profile',
        'status' => 'draft',
        'active_branch' => 'main',
        'main_branch_locked' => false,
        'source' => json_encode(['type' => 'blank'], JSON_THROW_ON_ERROR),
        'meta' => json_encode(['source' => 'legacy'], JSON_THROW_ON_ERROR),
        'created_at' => '2026-05-26 11:50:00',
        'updated_at' => '2026-05-26 11:50:00',
    ]);

    DB::table('photon_profile_revisions')->insert([
        'id' => $mainRevisionId,
        'profile_id' => $profileId,
        'branch_name' => 'main',
        'parents' => json_encode([], JSON_THROW_ON_ERROR),
        'message' => 'Legacy snapshot',
        'actor' => json_encode(['id' => 'legacy-import', 'type' => 'system', 'label' => 'Legacy Import'], JSON_THROW_ON_ERROR),
        'change_summary' => json_encode(['created' => true], JSON_THROW_ON_ERROR),
        'tree_hash' => 'legacy-main-hash',
        'tree' => json_encode(profileBranchBoundaryTree('Imported Main Hero'), JSON_THROW_ON_ERROR),
        'created_at' => '2026-05-26 11:51:00',
        'updated_at' => '2026-05-26 11:51:00',
    ]);

    insertImportedProfileBranchEvent(
        profileId: $profileId,
        aggregateVersion: 1,
        branchName: 'main',
        headRevisionId: $mainRevisionId,
        createdFromRevisionId: $mainRevisionId,
        isMain: true,
        isLocked: false,
        directWritePolicy: 'read_only',
        recordedAt: '2026-05-26 11:52:00.000000',
    );

    expect(app(ProfileBranchProjectionReader::class)->branch($profileId, 'main'))->toBeNull()
        ->and(fn () => $manager->workspaceDashboard(new WebsiteProfileWorkspace($profileId, 'main')))
        ->toThrow(ProfileWorkspaceNotFoundException::class);
});

it('normalizes malformed direct-write policies with one set-based rollout update', function (): void {
    $manager = app(WebsiteProfileManager::class);
    $created = $manager->createProfile(
        'Policy Migration Rollout',
        WebsiteProfileSource::fromArray(['type' => 'blank']),
        actor: ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        tree: profileBranchBoundaryTree('Main Hero'),
    );

    $profileId = (string) $created['profile']['id'];
    $mainRevisionId = (string) $created['revision']['id'];

    $manager->createBranch(
        $profileId,
        'draft',
        $mainRevisionId,
        ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
    );
    $manager->createBranch(
        $profileId,
        'release',
        $mainRevisionId,
        ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
    );

    if (DB::connection()->getDriverName() === 'pgsql') {
        DB::statement('ALTER TABLE photon_profile_branches DROP CONSTRAINT IF EXISTS photon_profile_branches_direct_write_policy_check');
    }

    DB::table('photon_profile_branches')
        ->where('profile_id', $profileId)
        ->where('name', 'main')
        ->update(['direct_write_policy' => ' ALLOW ']);

    DB::table('photon_profile_branches')
        ->where('profile_id', $profileId)
        ->where('name', 'draft')
        ->update(['direct_write_policy' => 'deny']);

    DB::table('photon_profile_branches')->insert([
        'id' => (string) Str::uuid7(),
        'profile_id' => $profileId,
        'name' => 'imported-preview',
        'head_revision_id' => $mainRevisionId,
        'created_from_revision_id' => $mainRevisionId,
        'is_main' => false,
        'is_locked' => false,
        'direct_write_policy' => 'read_only',
        'created_by' => json_encode(['id' => 'legacy-import', 'type' => 'system', 'label' => 'Legacy Import'], JSON_THROW_ON_ERROR),
        'meta' => json_encode(['source' => 'legacy'], JSON_THROW_ON_ERROR),
        'created_at' => '2026-05-26 12:30:00',
        'updated_at' => '2026-05-26 12:30:00',
    ]);

    $migration = loadProfileBranchDirectWritePolicyNormalizationMigration();
    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $migration->up();
        /** @var list<array{query: string, bindings: array<int, mixed>, time?: float}> $queries */
        $queries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
    }

    $updateQueries = collect($queries)
        ->filter(static fn (array $query): bool => str_contains(strtolower($query['query']), 'update')
            && str_contains($query['query'], 'photon_profile_branches'))
        ->values()
        ->all();
    $policies = DB::table('photon_profile_branches')
        ->where('profile_id', $profileId)
        ->pluck('direct_write_policy', 'name')
        ->all();

    expect($updateQueries)->toHaveCount(1)
        ->and(strtolower($updateQueries[0]['query']))->toContain('case')
        ->and(strtolower($updateQueries[0]['query']))->toContain('where')
        ->and($policies)->toMatchArray([
            'main' => 'allowed',
            'draft' => 'forbidden',
            'release' => 'allowed',
            'imported-preview' => 'forbidden',
        ]);
});

it('batches dashboard main-branch policy reads across projected profiles only', function (): void {
    $manager = app(WebsiteProfileManager::class);

    $projectedProfile = $manager->createProfile(
        'Projected Dashboard Profile',
        WebsiteProfileSource::fromArray(['type' => 'blank']),
        actor: ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        tree: profileBranchBoundaryTree('Projected Hero'),
    );

    $projectedProfileId = (string) $projectedProfile['profile']['id'];
    $projectedMainRevisionId = (string) $projectedProfile['revision']['id'];
    $legacyProfileId = (string) Str::uuid7();
    $legacyMainRevisionId = (string) Str::uuid7();

    DB::table('photon_profiles')->insert([
        'id' => $legacyProfileId,
        'key' => 'legacy-dashboard-profile',
        'name' => 'Legacy Dashboard Profile',
        'status' => 'draft',
        'active_branch' => 'main',
        'main_branch_locked' => false,
        'source' => json_encode(['type' => 'blank'], JSON_THROW_ON_ERROR),
        'meta' => json_encode(['source' => 'legacy'], JSON_THROW_ON_ERROR),
        'created_at' => '2026-05-26 12:00:00',
        'updated_at' => '2026-05-26 12:00:00',
    ]);

    // Legacy-imported branch state still shares the physical projection table,
    // so seed it directly and prove the dashboard path still batches reads
    // through the supported reader contract across both ownership surfaces.
    DB::table('photon_profile_branches')->insert([
        'id' => (string) Str::uuid7(),
        'profile_id' => $legacyProfileId,
        'name' => 'main',
        'head_revision_id' => $legacyMainRevisionId,
        'created_from_revision_id' => $legacyMainRevisionId,
        'is_main' => true,
        'is_locked' => false,
        'direct_write_policy' => 'forbidden',
        'created_by' => json_encode(['id' => 'legacy-import', 'type' => 'system', 'label' => 'Legacy Import'], JSON_THROW_ON_ERROR),
        'meta' => json_encode(['source' => 'legacy'], JSON_THROW_ON_ERROR),
        'created_at' => '2026-05-26 12:00:00',
        'updated_at' => '2026-05-26 12:00:00',
    ]);

    ['result' => $dashboard, 'queries' => $queries] = captureLoggedQueries(
        static fn (): array => $manager->workspaceDashboard(new WebsiteProfileWorkspace($projectedProfileId, 'main')),
    );

    $profilesById = collect($dashboard['profiles'])->keyBy('id');
    $projectionPolicyQueries = profileBranchProjectionPolicyQueries($queries);
    $importedPolicyQueries = importedMainPolicyQueries($queries);

    expect($profilesById->keys()->all())
        ->toContain($projectedProfileId)
        ->not->toContain($legacyProfileId)
        ->and($profilesById->get($projectedProfileId)['branchPolicies']['mainDirectWritePolicy'] ?? null)->toBe('allowed')
        ->and($projectionPolicyQueries)->toHaveCount(1)
        ->and($projectionPolicyQueries[0]['query'])->toContain('photon_profile_branches')
        ->and($projectionPolicyQueries[0]['bindings'])->toContain($projectedProfileId, 'main')
        ->and($projectionPolicyQueries[0]['bindings'])->not->toContain($legacyProfileId)
        ->and($importedPolicyQueries)->toBe([])
        ->and(profileBranchImportedQueryCount($queries))->toBe(0)
        ->and($dashboard['branch']['headRevisionId'] ?? null)->toBe($projectedMainRevisionId);
});

it('does not hydrate imported branch events from runtime dashboard under scale', function (): void {
    $manager = app(WebsiteProfileManager::class);
    $created = $manager->createProfile(
        'Imported Branch Query Shape',
        WebsiteProfileSource::fromArray(['type' => 'blank']),
        actor: ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
        tree: profileBranchBoundaryTree('Projected Main Hero'),
    );

    $profileId = (string) $created['profile']['id'];
    $projectedMainRevisionId = (string) $created['revision']['id'];
    $latestHeadsByBranch = [];

    foreach (range(0, 3000) as $offset) {
        $branchName = match ($offset % 4) {
            0 => 'legacy-a',
            1 => 'legacy-b',
            2 => 'legacy-c',
            default => 'main',
        };
        $headRevisionId = (string) Str::uuid7();

        if ($branchName !== 'main') {
            $latestHeadsByBranch[$branchName] = $headRevisionId;
        }

        insertImportedProfileBranchEvent(
            profileId: $profileId,
            aggregateVersion: 5000 + $offset,
            branchName: $branchName,
            headRevisionId: $headRevisionId,
            createdFromRevisionId: $projectedMainRevisionId,
            isMain: $branchName === 'main',
            isLocked: $branchName === 'legacy-b',
            directWritePolicy: match ($branchName) {
                'legacy-c' => 'deny',
                'main' => 'deny',
                default => 'allow',
            },
            recordedAt: profileBranchBoundaryPartitionTimestamp(1000 + $offset),
        );
    }

    $importedEventCount = DB::table(EventStore::TABLE)
        ->where('aggregate_type', ProfileAggregate::TYPE)
        ->where('aggregate_id', $profileId)
        ->where('event_type', ProfileBranchImported::class)
        ->count();

    ['result' => $dashboard, 'queries' => $queries] = captureLoggedQueries(
        static fn (): array => $manager->workspaceDashboard(new WebsiteProfileWorkspace($profileId, 'main')),
    );

    $branchesByName = collect($dashboard['branches'])->keyBy('name');
    $importedBranchQueries = importedBranchListQueries($queries);

    expect($importedEventCount)->toBe(3001)
        ->and($branchesByName->keys()->all())->toEqualCanonicalizing(['main'])
        ->and($branchesByName->get('main')['headRevisionId'] ?? null)->toBe($projectedMainRevisionId)
        ->and($branchesByName->get('main')['directWritePolicy'] ?? null)->toBe('allowed')
        ->and($importedBranchQueries)->toBe([])
        ->and(profileBranchImportedQueryCount($queries))->toBe(0);
});

it('does not issue imported-main fallback queries from the live dashboard on postgresql', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Requires PostgreSQL EXPLAIN output.');
    }

    $manager = app(WebsiteProfileManager::class);
    $profileIds = [];
    $mainBranchRecordedAt = profileBranchBoundaryPartitionTimestamp(0);

    foreach (range(1, 3) as $profileNumber) {
        $created = $manager->createProfile(
            sprintf('Indexed Profile %d', $profileNumber),
            WebsiteProfileSource::fromArray(['type' => 'blank']),
            actor: ['id' => 'boundary-test', 'type' => 'test', 'label' => 'Boundary Test'],
            tree: profileBranchBoundaryTree(sprintf('Indexed Hero %d', $profileNumber)),
        );

        $profileId = (string) $created['profile']['id'];
        $profileIds[] = $profileId;
        $mainRevisionId = (string) $created['revision']['id'];

        foreach (range(0, 3000) as $offset) {
            insertImportedProfileBranchEvent(
                profileId: $profileId,
                aggregateVersion: 1000 + ($profileNumber * 100) + $offset,
                branchName: $offset === 3000 ? 'main' : sprintf('legacy-%d', $offset),
                headRevisionId: (string) Str::uuid7(),
                createdFromRevisionId: $mainRevisionId,
                isMain: $offset === 3000,
                isLocked: false,
                directWritePolicy: 'allow',
                recordedAt: $offset === 3000
                    ? $mainBranchRecordedAt
                    : profileBranchBoundaryPartitionTimestamp(($profileNumber * 3500) + $offset + 1),
            );
        }
    }

    foreach (range(1, 3000) as $extraProfileNumber) {
        insertImportedProfileBranchEvent(
            profileId: (string) Str::uuid7(),
            aggregateVersion: 8000 + $extraProfileNumber,
            branchName: 'main',
            headRevisionId: (string) Str::uuid7(),
            createdFromRevisionId: (string) Str::uuid7(),
            isMain: true,
            isLocked: false,
            directWritePolicy: 'allow',
            recordedAt: profileBranchBoundaryPartitionTimestamp(20000 + $extraProfileNumber),
        );
    }

    DB::statement('ANALYZE photon_events');

    ['queries' => $queries] = captureLoggedQueries(
        static fn (): array => $manager->workspaceDashboard(new WebsiteProfileWorkspace($profileIds[0], 'main')),
    );
    $importedPolicyQueries = importedMainPolicyQueries($queries);

    expect($importedPolicyQueries)->toBe([])
        ->and(profileBranchImportedQueryCount($queries))->toBe(0);
});

/**
 * @return array<string, mixed>
 */
function profileBranchBoundaryTree(string $title): array
{
    return [
        'pages' => [
            'page:home' => [
                'document' => [
                    'locales' => [
                        'en' => [
                            'id' => 'home',
                            'name' => 'Home',
                            'route' => '/',
                            'updatedAt' => now()->toISOString(),
                            'blocks' => [
                                [
                                    'id' => 'hero',
                                    'module' => 'marketing-demo',
                                    'type' => 'hero-spotlight',
                                    'props' => [
                                        'title' => $title,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'settings' => [
                    'page' => [
                        'name' => 'Home',
                        'path' => '/',
                    ],
                    'template' => [],
                    'record' => [],
                ],
                'resources' => [],
                'seo' => [
                    'page' => [
                        'title' => $title,
                    ],
                    'template' => [],
                    'record' => [],
                ],
            ],
        ],
        'site' => [
            'regions' => [],
            'settings' => [],
        ],
    ];
}

function insertImportedProfileBranchEvent(
    string $profileId,
    int $aggregateVersion,
    string $branchName,
    string $headRevisionId,
    ?string $createdFromRevisionId,
    bool $isMain,
    bool $isLocked,
    string $directWritePolicy,
    string $recordedAt,
): void {
    DB::table(EventStore::TABLE)->insert([
        'event_id' => (string) Str::uuid7(),
        'aggregate_type' => ProfileAggregate::TYPE,
        'aggregate_id' => $profileId,
        'aggregate_version' => $aggregateVersion,
        'event_type' => ProfileBranchImported::class,
        'schema_version' => ProfileBranchImported::schemaVersion(),
        'payload' => json_encode([
            'profileId' => $profileId,
            'legacyBranchId' => (string) Str::uuid7(),
            'releaseId' => (string) Str::uuid7(),
            'profile' => [
                'key' => 'boundary-profile',
                'name' => 'Boundary Profile',
                'status' => 'draft',
                'active_branch' => 'main',
                'main_branch_locked' => false,
                'source' => ['type' => 'blank'],
                'meta' => [],
            ],
            'branchName' => $branchName,
            'branchState' => ProfileBranchImported::STATE_DRAFT,
            'headRevisionId' => $headRevisionId,
            'createdFromRevisionId' => $createdFromRevisionId,
            'isMain' => $isMain,
            'isLocked' => $isLocked,
            'directWritePolicy' => $directWritePolicy,
            'createdBy' => ['id' => 'legacy-import', 'type' => 'system', 'label' => 'Legacy Import'],
            'meta' => ['source' => 'legacy'],
            'treeHash' => 'legacy-tree-hash',
            'tree' => [],
        ], JSON_THROW_ON_ERROR),
        'metadata' => json_encode([
            'parent_event_id' => null,
            'correlation_id' => null,
            'is_correction' => false,
            'is_internal' => false,
            'legacy_source' => 'legacy-profile-branch',
            'imported_at' => $recordedAt,
            'original_record_id' => null,
            'is_legacy' => true,
            'corrects_event_id' => null,
            'restored_from' => null,
            'command_id' => null,
            'causation_id' => null,
            'actor' => null,
            'inverse_events' => [],
            'body_locale' => null,
            'erased' => false,
            'erased_at' => null,
            'erased_subject' => null,
            'erased_fields' => [],
        ], JSON_THROW_ON_ERROR),
        'parent_event_id' => null,
        'release_id' => null,
        'operation_id' => null,
        'correlation_id' => null,
        'effective_at' => $recordedAt,
        'recorded_at' => $recordedAt,
        'bumps_aggregate_version' => true,
    ]);
}

/**
 * @return list<class-string|string>
 */
function projectionBoundaryConstructorTypes(object $service): array
{
    $constructor = (new ReflectionClass($service))->getConstructor();

    if ($constructor === null) {
        return [];
    }

    return array_values(array_map(
        static fn (ReflectionParameter $parameter): string => $parameter->getType() instanceof ReflectionNamedType
            ? $parameter->getType()->getName()
            : 'mixed',
        $constructor->getParameters(),
    ));
}

function rebindWebsiteProfileManagerWithProjectionReader(
    string $profileId,
    string $directWritePolicy,
): WebsiteProfileManager {
    $reader = app(ProfileBranchProjectionReader::class);

    app()->forgetInstance(WebsiteProfileManager::class);
    app()->instance(ProfileBranchProjectionReader::class, new class($reader, $profileId, $directWritePolicy) implements ProfileBranchProjectionReader
    {
        public function __construct(
            private readonly ProfileBranchProjectionReader $reader,
            private readonly string $profileId,
            private readonly string $directWritePolicy,
        ) {}

        public function exists(string $profileId, string $branchName): bool
        {
            return $this->reader->exists($profileId, $branchName);
        }

        public function headRevisionId(string $profileId, string $branchName): ?string
        {
            return $this->reader->headRevisionId($profileId, $branchName);
        }

        public function branch(string $profileId, string $branchName): ?array
        {
            $branch = $this->reader->branch($profileId, $branchName);

            return $this->overridePolicy($profileId, $branchName, $branch);
        }

        public function branches(string $profileId): array
        {
            return array_values(array_map(
                fn (array $branch): array => $this->overridePolicy($profileId, (string) ($branch['name'] ?? ''), $branch) ?? $branch,
                $this->reader->branches($profileId),
            ));
        }

        public function branchesByNames(string $profileId, array $branchNames): array
        {
            $branches = $this->reader->branchesByNames($profileId, $branchNames);

            foreach ($branches as $branchName => $branch) {
                $branches[$branchName] = $this->overridePolicy($profileId, (string) $branchName, $branch) ?? $branch;
            }

            return $branches;
        }

        public function branchesByProfileIds(array $profileIds): array
        {
            $branchesByProfileId = $this->reader->branchesByProfileIds($profileIds);

            foreach ($branchesByProfileId as $currentProfileId => $branches) {
                $branchesByProfileId[$currentProfileId] = array_values(array_map(
                    fn (array $branch): array => $this->overridePolicy(
                        (string) $currentProfileId,
                        (string) ($branch['name'] ?? ''),
                        $branch,
                    ) ?? $branch,
                    $branches,
                ));
            }

            return $branchesByProfileId;
        }

        public function mainBranchPoliciesByProfileIds(array $profileIds): array
        {
            $policies = $this->reader->mainBranchPoliciesByProfileIds($profileIds);

            if (in_array($this->profileId, $profileIds, true)) {
                $policies[$this->profileId] = $this->directWritePolicy;
            }

            return $policies;
        }

        /**
         * @param  array<string, mixed>|null  $branch
         * @return array<string, mixed>|null
         */
        private function overridePolicy(string $profileId, string $branchName, ?array $branch): ?array
        {
            if ($branch === null || $profileId !== $this->profileId || $branchName !== 'main') {
                return $branch;
            }

            return [
                ...$branch,
                'direct_write_policy' => $this->directWritePolicy,
                'directWritePolicy' => $this->directWritePolicy,
            ];
        }
    });

    return app(WebsiteProfileManager::class);
}

/**
 * @param  callable(): array<string, mixed>  $callback
 * @return array{
 *     result: array<string, mixed>,
 *     queries: list<array{query: string, bindings: array<int, mixed>, time?: float}>
 * }
 */
function captureLoggedQueries(callable $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        /** @var array<string, mixed> $result */
        $result = $callback();

        /** @var list<array{query: string, bindings: array<int, mixed>, time?: float}> $queries */
        $queries = DB::getQueryLog();

        return [
            'result' => $result,
            'queries' => $queries,
        ];
    } finally {
        DB::disableQueryLog();
    }
}

/**
 * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
 * @return list<array{query: string, bindings: array<int, mixed>}>
 */
function profileBranchTableQueries(array $queries): array
{
    return collect($queries)
        ->filter(static fn (array $query): bool => str_contains($query['query'], 'photon_profile_branches'))
        ->map(static fn (array $query): array => [
            'query' => strtolower($query['query']),
            'bindings' => $query['bindings'],
        ])
        ->values()
        ->all();
}

function dispatchProfileProjectorEvent(
    ProfileProjector $projector,
    Event $event,
    string $aggregateId,
    int $aggregateVersion,
    string $recordedAt,
): void {
    app(ProjectorContext::class)->dispatching(
        new ProjectorDispatchContext(
            releaseId: null,
            aggregateType: ProfileAggregate::TYPE,
            aggregateId: $aggregateId,
            aggregateVersion: $aggregateVersion,
            recordedAt: new DateTimeImmutable($recordedAt, new DateTimeZone('UTC')),
        ),
        static fn (): mixed => $projector->on($event),
    );
}

/**
 * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
 */
function profileBranchImportedQueryCount(array $queries): int
{
    return collect($queries)
        ->filter(function (array $query): bool {
            if (! str_contains($query['query'], 'photon_events')) {
                return false;
            }

            return in_array(ProfileBranchImported::class, $query['bindings'], true)
                || str_contains(strtolower($query['query']), strtolower(ProfileBranchImported::class));
        })
        ->count();
}

/**
 * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
 * @return list<array{query: string, bindings: array<int, mixed>}>
 */
function profileBranchProjectionPolicyQueries(array $queries): array
{
    return collect($queries)
        ->filter(static fn (array $query): bool => str_contains($query['query'], 'photon_profile_branches')
            && str_contains(strtolower($query['query']), ' in ')
            && in_array('main', $query['bindings'], true))
        ->map(static fn (array $query): array => [
            'query' => strtolower($query['query']),
            'bindings' => $query['bindings'],
        ])
        ->values()
        ->all();
}

/**
 * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
 * @return list<array{query: string, bindings: array<int, mixed>}>
 */
function importedMainPolicyQueries(array $queries): array
{
    return collect($queries)
        ->filter(function (array $query): bool {
            $sql = strtolower($query['query']);
            if (! str_contains($query['query'], 'photon_events')) {
                return false;
            }

            $importsProfileBranches = in_array(ProfileBranchImported::class, $query['bindings'], true)
                || str_contains($sql, strtolower(ProfileBranchImported::class));

            if (! $importsProfileBranches) {
                return false;
            }

            return str_contains($sql, 'direct_write_policy')
                && (str_contains($sql, 'distinct on (aggregate_id)')
                    || str_contains($sql, 'latest_imported_main_branches')
                    || str_contains($sql, 'max(append_order)'));
        })
        ->map(static fn (array $query): array => [
            'query' => $query['query'],
            'bindings' => $query['bindings'],
        ])
        ->values()
        ->all();
}

/**
 * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
 * @return list<array{query: string, bindings: array<int, mixed>}>
 */
function importedBranchListQueries(array $queries): array
{
    return collect($queries)
        ->filter(function (array $query): bool {
            $sql = strtolower($query['query']);
            if (! str_contains($query['query'], 'photon_events')) {
                return false;
            }

            $importsProfileBranches = in_array(ProfileBranchImported::class, $query['bindings'], true)
                || str_contains($sql, strtolower(ProfileBranchImported::class));

            if (! $importsProfileBranches || str_contains($sql, 'direct_write_policy')) {
                return false;
            }

            return str_contains($sql, 'branch_name')
                && (str_contains($sql, 'distinct on (')
                    || str_contains($sql, 'latest_imported_branches')
                    || str_contains($sql, 'max(append_order)'));
        })
        ->map(static fn (array $query): array => [
            'query' => $query['query'],
            'bindings' => $query['bindings'],
        ])
        ->values()
        ->all();
}

/**
 * @param  array<int, mixed>  $bindings
 */
function explainLoggedSelectQuery(string $query, array $bindings): string
{
    return collect(DB::select('EXPLAIN '.$query, $bindings))
        ->map(static fn (object $row): string => (string) ($row->{'QUERY PLAN'} ?? ''))
        ->map(static fn (string $line): string => strtolower($line))
        ->implode("\n");
}

function importedMainPlanUsesIndex(string $plan): bool
{
    foreach ([
        'index scan using ',
        'index only scan using ',
        'bitmap index scan on ',
    ] as $prefix) {
        $needle = strtolower($prefix.'photon_events_');

        if (str_contains($plan, $needle) && str_contains($plan, 'profile_imported_main_latest_idx')) {
            return true;
        }
    }

    return false;
}

function profileBranchBoundaryPartitionTimestamp(int $offsetMinutes): string
{
    return now()
        ->startOfMonth()
        ->setTime(13, 0)
        ->addMinutes($offsetMinutes)
        ->format('Y-m-d H:i:s.u');
}

function loadProfileBranchDirectWritePolicyNormalizationMigration(): object
{
    foreach ([
        '/home/user/ws/apps/photon/pkg/php/photon-foundation/photon/database/migrations/2026_05_26_000000_normalize_photon_profile_branch_direct_write_policies.php',
        '/var/pkg/photon-foundation/photon/database/migrations/2026_05_26_000000_normalize_photon_profile_branch_direct_write_policies.php',
    ] as $path) {
        if (is_file($path)) {
            return require $path;
        }
    }

    throw new RuntimeException('Profile branch direct-write policy normalization migration not found.');
}
