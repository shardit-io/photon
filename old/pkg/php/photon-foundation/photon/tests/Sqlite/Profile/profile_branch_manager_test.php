<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\Profile\Aggregates\Profile as ProfileAggregate;
use Init\Photon\Profile\Commands\CreateBranch;
use Init\Photon\Profile\Events\ProfileBranchCreated;
use Init\Photon\Profile\Events\ProfileBranchImported;
use Init\Photon\Profiles\Exceptions\ProfileBranchAlreadyExistsException;
use Init\Photon\Profiles\Exceptions\ProfileWorkspaceNotFoundException;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;

beforeEach(function (): void {
    Config::set('photon.versioned_state.async.dispatch_drain_job', false);
    ensureBranchManagerBoundaryTables();
});

it('creates branches from explicit revisions and from the active-head fallback with one authoritative revision lookup per manager request without rewriting main-branch ownership', function (): void {
    $manager = app(WebsiteProfileManager::class);
    $ownerActor = branchManagerActor('main-owner', 'Main Owner');
    $branchActor = branchManagerActor('branch-actor', 'Branch Actor');
    ['profileId' => $profileId, 'mainRevisionId' => $mainRevisionId] = seedProjectedBranchableProfile($ownerActor);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $draftBranch = $manager->createBranch($profileId, 'draft', $mainRevisionId, $branchActor);
    $explicitQueries = DB::getQueryLog();
    DB::disableQueryLog();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $reviewBranch = $manager->createBranch($profileId, 'review', null, $branchActor);
    $fallbackQueries = DB::getQueryLog();
    DB::disableQueryLog();
    $mainCreator = DB::table('photon_profile_branches')
        ->where('profile_id', $profileId)
        ->where('name', 'main')
        ->value('created_by');
    $draftCreator = DB::table('photon_profile_branches')
        ->where('profile_id', $profileId)
        ->where('name', 'draft')
        ->value('created_by');
    $reviewCreator = DB::table('photon_profile_branches')
        ->where('profile_id', $profileId)
        ->where('name', 'review')
        ->value('created_by');

    expect($draftBranch)->toMatchArray([
        'profileId' => $profileId,
        'name' => 'draft',
        'headRevisionId' => $mainRevisionId,
        'createdFromRevisionId' => $mainRevisionId,
        'isMain' => false,
    ])->and($reviewBranch)->toMatchArray([
        'profileId' => $profileId,
        'name' => 'review',
        'headRevisionId' => $mainRevisionId,
        'createdFromRevisionId' => $mainRevisionId,
        'isMain' => false,
    ])->and(projectedBranchLookupQueries($explicitQueries, $profileId, 'draft'))->toHaveCount(1)
        ->and(projectedBranchLookupQueries($fallbackQueries, $profileId, 'review'))->toHaveCount(1)
        ->and(branchHydrationQueries($explicitQueries))->toHaveCount(0)
        ->and(branchHydrationQueries($fallbackQueries))->toHaveCount(0)
        ->and(importedBranchHydrationQueries($explicitQueries))->toHaveCount(0)
        ->and(importedBranchHydrationQueries($fallbackQueries))->toHaveCount(0)
        ->and(narrowRevisionLookupQueries($explicitQueries, $profileId, $mainRevisionId))->toHaveCount(1)
        ->and(narrowRevisionLookupQueries($fallbackQueries, $profileId, $mainRevisionId))->toHaveCount(1)
        ->and(wideRevisionHydrationQueries($explicitQueries))->toHaveCount(0)
        ->and(wideRevisionHydrationQueries($fallbackQueries))->toHaveCount(0)
        ->and(count($explicitQueries))->toBeLessThanOrEqual(16)
        ->and(count($fallbackQueries))->toBeLessThanOrEqual(18)
        ->and(json_decode((string) $mainCreator, true, flags: JSON_THROW_ON_ERROR))->toBe($ownerActor)
        ->and(json_decode((string) $draftCreator, true, flags: JSON_THROW_ON_ERROR))->toBe($branchActor)
        ->and(json_decode((string) $reviewCreator, true, flags: JSON_THROW_ON_ERROR))->toBe($branchActor)
        ->and(DB::table('photon_profile_branches')->where('profile_id', $profileId)->count())->toBe(3)
        ->and(profileEventCount($profileId))->toBe(2);
});

it('ignores imported-only branch events when creating a projected branch', function (): void {
    $manager = app(WebsiteProfileManager::class);
    $actor = branchManagerActor();
    ['profileId' => $profileId, 'mainRevisionId' => $mainRevisionId] = seedProjectedBranchableProfile($actor);

    insertImportedVisibleBranchEvent(
        profileId: $profileId,
        branchName: 'legacy-only',
        sourceRevisionId: $mainRevisionId,
    );

    $branch = $manager->createBranch($profileId, 'legacy-only', $mainRevisionId, $actor);

    expect($branch['name'] ?? null)->toBe('legacy-only')
        ->and(DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'legacy-only')
            ->exists())->toBeTrue()
        ->and(profileEventCount($profileId))->toBe(2);
});

it('rejects invalid profile ids and unsupported branch names before dispatch', function (): void {
    $manager = app(WebsiteProfileManager::class);
    $actor = branchManagerActor();
    ['profileId' => $profileId] = seedProjectedBranchableProfile($actor);
    $profileViewCountBefore = DB::table('photon_profile_views')->count();
    $eventCountBefore = DB::table('photon_events')->count();

    expect(fn () => $manager->createBranch('not-a-uuid', 'draft', null, $actor))
        ->toThrow(InvalidArgumentException::class, 'Profile aggregate ids must use canonical lower-case UUID text.');
    expect(fn () => $manager->createBranch($profileId, '   ', null, $actor))
        ->toThrow(InvalidArgumentException::class, 'Branch name is required.');
    expect(fn () => $manager->createBranch($profileId, "draft\u{200B}copy", null, $actor))
        ->toThrow(InvalidArgumentException::class, 'Branch name may contain only ASCII letters, numbers, spaces, dots, underscores, and hyphens.');
    expect(fn () => $manager->createBranch($profileId, 'main', null, $actor))
        ->toThrow(InvalidArgumentException::class, 'Branch name "main" is reserved.');

    expect(DB::table('photon_profile_views')->count())->toBe($profileViewCountBefore)
        ->and(DB::table('photon_events')->count())->toBe($eventCountBefore)
        ->and(profileEventCount($profileId))->toBe(0)
        ->and(DB::table('photon_profile_branches')->where('profile_id', $profileId)->count())->toBe(1);
});

it('fails closed when the source revision is missing or belongs to another profile', function (): void {
    $manager = app(WebsiteProfileManager::class);
    $actor = branchManagerActor();
    ['profileId' => $profileId] = seedProjectedBranchableProfile($actor);
    ['mainRevisionId' => $foreignRevisionId] = seedProjectedBranchableProfile($actor);
    $missingRevisionId = (string) Str::uuid7();
    $profileViewCountBefore = DB::table('photon_profile_views')->count();
    $eventCountBefore = DB::table('photon_events')->count();

    expect(fn () => $manager->createBranch($profileId, 'missing-source', $missingRevisionId, $actor))
        ->toThrow(ProfileWorkspaceNotFoundException::class);

    expect(DB::table('photon_profile_views')->count())->toBe($profileViewCountBefore)
        ->and(DB::table('photon_events')->count())->toBe($eventCountBefore)
        ->and(profileEventCount($profileId))->toBe(0)
        ->and(DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'missing-source')
            ->exists())->toBeFalse();

    expect(fn () => $manager->createBranch($profileId, 'foreign-source', $foreignRevisionId, $actor))
        ->toThrow(ProfileWorkspaceNotFoundException::class);

    expect(DB::table('photon_profile_views')->count())->toBe($profileViewCountBefore)
        ->and(DB::table('photon_events')->count())->toBe($eventCountBefore)
        ->and(profileEventCount($profileId))->toBe(0)
        ->and(DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'foreign-source')
            ->exists())->toBeFalse()
        ->and(DB::table('photon_profile_branches')->where('profile_id', $profileId)->count())->toBe(1);
});

it('fails closed on direct CreateBranch command dispatch when the source revision is missing or belongs to another profile', function (): void {
    $bus = app(CommandBus::class);
    $actor = branchManagerActor();
    ['profileId' => $profileId] = seedProjectedBranchableProfile($actor);
    ['mainRevisionId' => $foreignRevisionId] = seedProjectedBranchableProfile(branchManagerActor('foreign-owner', 'Foreign Owner'));
    $missingRevisionId = (string) Str::uuid7();
    $eventCountBefore = DB::table('photon_events')->count();

    foreach ([
        ['revisionId' => $missingRevisionId, 'branch' => 'command-missing'],
        ['revisionId' => $foreignRevisionId, 'branch' => 'command-foreign'],
    ] as $case) {
        expect(fn () => $bus->dispatch(new CreateBranch(
            profileId: $profileId,
            branchName: $case['branch'],
            fromRevisionId: $case['revisionId'],
            actor: $actor,
        )))->toThrow(ProfileWorkspaceNotFoundException::class, 'Website profile revision not found.');

        expect(DB::table('photon_events')->count())->toBe($eventCountBefore)
            ->and(profileEventCount($profileId))->toBe(0)
            ->and(DB::table('photon_profile_branches')
                ->where('profile_id', $profileId)
                ->where('name', $case['branch'])
                ->exists())->toBeFalse();
    }
});

it('rolls back direct ProfileBranchCreated appends when the source revision is missing or belongs to another profile', function (): void {
    $actor = branchManagerActor();
    ['profileId' => $profileId] = seedProjectedBranchableProfile($actor);
    ['mainRevisionId' => $foreignRevisionId] = seedProjectedBranchableProfile(branchManagerActor('foreign-owner', 'Foreign Owner'));
    $missingRevisionId = (string) Str::uuid7();
    $eventCountBefore = DB::table('photon_events')->count();

    foreach ([
        ['revisionId' => $missingRevisionId, 'branch' => 'append-missing'],
        [
            'revisionId' => $foreignRevisionId,
            'branch' => 'append-foreign',
        ],
    ] as $case) {
        expect(fn () => app(EventStore::class)->append(
            new ProfileBranchCreated(
                profileId: $profileId,
                branchName: $case['branch'],
                fromRevisionId: $case['revisionId'],
                actor: branchManagerActor('append-actor', 'Append Actor'),
            ),
            ProfileAggregate::TYPE,
            $profileId,
            profileEventCount($profileId),
            new AppendContext(
                recordedAt: new DateTimeImmutable('2026-06-03 12:25:00', new DateTimeZone('UTC')),
            ),
        ))->toThrow(LogicException::class, sprintf(
            'ProfileProjector requires source revision "%s" to belong to profile "%s".',
            $case['revisionId'],
            $profileId,
        ));

        expect(DB::table('photon_events')->count())->toBe($eventCountBefore)
            ->and(profileEventCount($profileId))->toBe(0)
            ->and(DB::table('photon_profile_branches')
                ->where('profile_id', $profileId)
                ->where('name', $case['branch'])
                ->exists())->toBeFalse();
    }
});

it('uses one authoritative source-revision lookup on direct CreateBranch dispatches and direct ProfileBranchCreated appends', function (): void {
    $bus = app(CommandBus::class);
    $store = app(EventStore::class);
    $actor = branchManagerActor();
    ['profileId' => $profileId, 'mainRevisionId' => $mainRevisionId] = seedProjectedBranchableProfile($actor);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $bus->dispatch(new CreateBranch(
        profileId: $profileId,
        branchName: 'command-draft',
        fromRevisionId: $mainRevisionId,
        actor: $actor,
    ));
    $commandQueries = DB::getQueryLog();
    DB::disableQueryLog();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $store->append(
        new ProfileBranchCreated(
            profileId: $profileId,
            branchName: 'append-draft',
            fromRevisionId: $mainRevisionId,
            actor: branchManagerActor('append-actor', 'Append Actor'),
        ),
        ProfileAggregate::TYPE,
        $profileId,
        profileEventCount($profileId),
        new AppendContext(
            recordedAt: new DateTimeImmutable('2026-06-03 12:15:00', new DateTimeZone('UTC')),
        ),
    );
    $appendQueries = DB::getQueryLog();
    DB::disableQueryLog();

    expect(narrowRevisionLookupQueries($commandQueries, $profileId, $mainRevisionId))->toHaveCount(1)
        ->and(narrowRevisionLookupQueries($appendQueries, $profileId, $mainRevisionId))->toHaveCount(1)
        ->and(wideRevisionHydrationQueries($commandQueries))->toHaveCount(0)
        ->and(wideRevisionHydrationQueries($appendQueries))->toHaveCount(0)
        ->and(DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'command-draft')
            ->value('head_revision_id'))->toBe($mainRevisionId)
        ->and(DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'append-draft')
            ->value('head_revision_id'))->toBe($mainRevisionId)
        ->and(profileEventCount($profileId))->toBe(2);
});

it('rejects duplicate projected branch names on direct CreateBranch command dispatches without mutating the existing row', function (): void {
    $manager = app(WebsiteProfileManager::class);
    $bus = app(CommandBus::class);
    $ownerActor = branchManagerActor('main-owner', 'Main Owner');
    $branchActor = branchManagerActor('branch-owner', 'Branch Owner');
    ['profileId' => $profileId, 'mainRevisionId' => $mainRevisionId] = seedProjectedBranchableProfile($ownerActor);
    $manager->createBranch($profileId, 'draft', $mainRevisionId, $branchActor);
    $alternateRevisionId = insertProjectedRevision(
        profileId: $profileId,
        actor: $ownerActor,
        title: 'Alternate Source Revision',
    );
    $eventCountBefore = DB::table('photon_events')->count();

    expect(fn () => $bus->dispatch(new CreateBranch(
        profileId: $profileId,
        branchName: 'draft',
        fromRevisionId: $alternateRevisionId,
        actor: branchManagerActor('overwrite-attempt', 'Overwrite Attempt'),
    )))->toThrow(ProfileBranchAlreadyExistsException::class, 'Branch [draft] already exists.');

    expect(DB::table('photon_events')->count())->toBe($eventCountBefore)
        ->and(profileEventCount($profileId))->toBe(1)
        ->and(DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'draft')
            ->value('head_revision_id'))->toBe($mainRevisionId)
        ->and(DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'draft')
            ->value('created_from_revision_id'))->toBe($mainRevisionId)
        ->and(json_decode((string) DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'draft')
            ->value('created_by'), true, flags: JSON_THROW_ON_ERROR))->toBe($branchActor)
        ->and(DB::table('photon_profile_branches')->where('profile_id', $profileId)->count())->toBe(2);
});

it('rolls back duplicate projected branch names on direct ProfileBranchCreated appends without mutating the existing row', function (): void {
    $manager = app(WebsiteProfileManager::class);
    $store = app(EventStore::class);
    $ownerActor = branchManagerActor('main-owner', 'Main Owner');
    $branchActor = branchManagerActor('branch-owner', 'Branch Owner');
    ['profileId' => $profileId, 'mainRevisionId' => $mainRevisionId] = seedProjectedBranchableProfile($ownerActor);
    $manager->createBranch($profileId, 'draft', $mainRevisionId, $branchActor);
    $alternateRevisionId = insertProjectedRevision(
        profileId: $profileId,
        actor: $ownerActor,
        title: 'Projected Duplicate Attempt',
    );
    $eventCountBefore = DB::table('photon_events')->count();

    expect(fn () => $store->append(
        new ProfileBranchCreated(
            profileId: $profileId,
            branchName: 'draft',
            fromRevisionId: $alternateRevisionId,
            actor: branchManagerActor('append-overwrite', 'Append Overwrite'),
        ),
        ProfileAggregate::TYPE,
        $profileId,
        profileEventCount($profileId),
        new AppendContext(
            recordedAt: new DateTimeImmutable('2026-06-03 12:20:00', new DateTimeZone('UTC')),
        ),
    ))->toThrow(LogicException::class, sprintf(
        'ProfileProjector rejects already visible branch name "%s" for profile "%s".',
        'draft',
        $profileId,
    ));

    expect(DB::table('photon_events')->count())->toBe($eventCountBefore)
        ->and(profileEventCount($profileId))->toBe(1)
        ->and(DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'draft')
            ->value('head_revision_id'))->toBe($mainRevisionId)
        ->and(DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'draft')
            ->value('created_from_revision_id'))->toBe($mainRevisionId)
        ->and(json_decode((string) DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'draft')
            ->value('created_by'), true, flags: JSON_THROW_ON_ERROR))->toBe($branchActor)
        ->and(DB::table('photon_profile_branches')->where('profile_id', $profileId)->count())->toBe(2);
});

it('ignores imported-only branch events on direct CreateBranch command dispatches and direct ProfileBranchCreated appends', function (): void {
    $bus = app(CommandBus::class);
    $store = app(EventStore::class);
    $actor = branchManagerActor();
    ['profileId' => $commandProfileId, 'mainRevisionId' => $commandMainRevisionId] = seedProjectedBranchableProfile($actor);
    $alternateRevisionId = insertProjectedRevision(
        profileId: $commandProfileId,
        actor: $actor,
        title: 'Imported Visible Duplicate Attempt',
    );

    insertImportedVisibleBranchEvent(
        profileId: $commandProfileId,
        branchName: 'legacy-only',
        sourceRevisionId: $commandMainRevisionId,
    );

    $bus->dispatch(new CreateBranch(
        profileId: $commandProfileId,
        branchName: 'legacy-only',
        fromRevisionId: $alternateRevisionId,
        actor: branchManagerActor('command-overwrite', 'Command Overwrite'),
    ));

    expect(profileEventCount($commandProfileId))->toBe(2)
        ->and(DB::table('photon_profile_branches')
            ->where('profile_id', $commandProfileId)
            ->where('name', 'legacy-only')
            ->exists())->toBeTrue();

    ['profileId' => $appendProfileId, 'mainRevisionId' => $appendMainRevisionId] = seedProjectedBranchableProfile(
        branchManagerActor('append-owner', 'Append Owner'),
    );
    $appendRevisionId = insertProjectedRevision(
        profileId: $appendProfileId,
        actor: $actor,
        title: 'Imported Visible Append Attempt',
    );
    insertImportedVisibleBranchEvent(
        profileId: $appendProfileId,
        branchName: 'append-legacy-only',
        sourceRevisionId: $appendMainRevisionId,
    );

    $store->append(
        new ProfileBranchCreated(
            profileId: $appendProfileId,
            branchName: 'append-legacy-only',
            fromRevisionId: $appendRevisionId,
            actor: branchManagerActor('append-overwrite', 'Append Overwrite'),
        ),
        ProfileAggregate::TYPE,
        $appendProfileId,
        profileEventCount($appendProfileId),
        new AppendContext(
            recordedAt: new DateTimeImmutable('2026-06-03 12:25:00', new DateTimeZone('UTC')),
        ),
    );

    expect(profileEventCount($appendProfileId))->toBe(2)
        ->and(DB::table('photon_profile_branches')
            ->where('profile_id', $appendProfileId)
            ->where('name', 'append-legacy-only')
            ->exists())->toBeTrue();
});

function ensureBranchManagerBoundaryTables(): void
{
    if (! Schema::hasTable('photon_profile_revision_views')) {
        Schema::create('photon_profile_revision_views', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('profile_id')->index();
            $table->string('branch_name')->index();
            $table->json('parents')->nullable();
            $table->string('message')->default('Profile update');
            $table->json('actor')->nullable();
            $table->json('change_summary')->nullable();
            $table->string('tree_hash')->nullable();
            $table->json('tree');
            $table->timestamp('recorded_at', 6);
            $table->timestamp('imported_at', 6);
            $table->timestamp('created_at', 6);
            $table->timestamp('updated_at', 6);
        });
    }

    if (! Schema::hasTable('photon_projector_processed_events')) {
        Schema::create('photon_projector_processed_events', function (Blueprint $table): void {
            $table->string('projector');
            $table->uuid('event_id');
            $table->timestamp('processed_at')->useCurrent();
            $table->primary(['projector', 'event_id']);
        });
    }

    if (! Schema::hasTable('event_outbox')) {
        Schema::create('event_outbox', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('projector');
            $table->uuid('event_id');
            $table->unsignedBigInteger('append_order');
            $table->string('aggregate_type');
            $table->string('aggregate_id');
            $table->unsignedInteger('aggregate_version');
            $table->string('event_type');
            $table->timestamp('recorded_at')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('lock_expires_at')->nullable();
            $table->uuid('claim_token')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['projector', 'event_id'], 'event_outbox_projector_event_unique');
        });
    }

    if (! Schema::hasTable('photon_event_write_guards')) {
        Schema::create('photon_event_write_guards', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->unsignedBigInteger('append_order')->unique();
            $table->boolean('bumps_aggregate_version');
            $table->string('guard_aggregate_type')->nullable();
            $table->uuid('guard_aggregate_id')->nullable();
            $table->integer('guard_aggregate_version')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(
                ['guard_aggregate_type', 'guard_aggregate_id', 'guard_aggregate_version'],
                'photon_event_write_guards_aggregate_unique',
            );
        });
    }

    if (! Schema::hasTable('photon_event_partitions')) {
        Schema::create('photon_event_partitions', function (Blueprint $table): void {
            $table->string('partition_key')->primary();
            $table->timestamp('month_starts_at', 6);
            $table->timestamp('month_ends_at', 6);
            $table->string('state');
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedBigInteger('min_append_order')->nullable();
            $table->unsignedBigInteger('max_append_order')->nullable();
            $table->string('archive_path')->nullable();
            $table->string('archive_checksum')->nullable();
            $table->json('search_index')->nullable();
            $table->timestamp('verified_at', 6)->nullable();
            $table->timestamp('archived_at', 6)->nullable();
            $table->timestamp('purged_at', 6)->nullable();
            $table->text('alarm_reason')->nullable();
            $table->timestamp('health_checked_at', 6)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }
}

/**
 * @param  array<string, mixed>  $actor
 * @return array{profileId: string, mainRevisionId: string}
 */
function seedProjectedBranchableProfile(array $actor): array
{
    $profileId = (string) Str::uuid7();
    $mainRevisionId = (string) Str::uuid7();
    $timestamp = '2026-06-03 12:00:00.000000';
    $title = 'Branch Manager '.Str::lower(Str::random(8));

    DB::table('photon_profile_views')->insert([
        'id' => $profileId,
        'key' => 'branch-manager-'.Str::lower(Str::random(8)),
        'name' => $title,
        'status' => 'draft',
        'active_branch' => 'main',
        'main_branch_locked' => false,
        'source' => json_encode(['type' => 'blank'], JSON_THROW_ON_ERROR),
        'meta' => json_encode([], JSON_THROW_ON_ERROR),
        'latest_revision_id' => $mainRevisionId,
        'latest_branch_name' => 'main',
        'latest_tree' => json_encode(branchManagerTree($title), JSON_THROW_ON_ERROR),
        'latest_tree_hash' => 'main-tree-hash',
        'latest_recorded_at' => $timestamp,
        'latest_imported_at' => $timestamp,
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ]);

    DB::table('photon_profile_revision_views')->insert([
        'id' => $mainRevisionId,
        'profile_id' => $profileId,
        'branch_name' => 'main',
        'parents' => json_encode([], JSON_THROW_ON_ERROR),
        'message' => 'Seed main revision',
        'actor' => json_encode($actor, JSON_THROW_ON_ERROR),
        'change_summary' => json_encode(['created' => true], JSON_THROW_ON_ERROR),
        'tree_hash' => 'seed-main-hash',
        'tree' => json_encode(branchManagerTree($title), JSON_THROW_ON_ERROR),
        'recorded_at' => $timestamp,
        'imported_at' => $timestamp,
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ]);

    DB::table('photon_profile_branches')->insert([
        'id' => (string) Str::uuid7(),
        'profile_id' => $profileId,
        'name' => 'main',
        'head_revision_id' => $mainRevisionId,
        'created_from_revision_id' => $mainRevisionId,
        'is_main' => true,
        'is_locked' => false,
        'direct_write_policy' => 'allowed',
        'created_by' => json_encode($actor, JSON_THROW_ON_ERROR),
        'meta' => json_encode([], JSON_THROW_ON_ERROR),
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ]);

    return [
        'profileId' => $profileId,
        'mainRevisionId' => $mainRevisionId,
    ];
}

function insertProjectedRevision(
    string $profileId,
    array $actor,
    string $title,
    ?string $revisionId = null,
    string $recordedAt = '2026-06-03 12:10:00.000000',
): string {
    $revisionId ??= (string) Str::uuid7();

    DB::table('photon_profile_revision_views')->insert([
        'id' => $revisionId,
        'profile_id' => $profileId,
        'branch_name' => 'main',
        'parents' => json_encode([], JSON_THROW_ON_ERROR),
        'message' => 'Additional source revision',
        'actor' => json_encode($actor, JSON_THROW_ON_ERROR),
        'change_summary' => json_encode(['updated' => true], JSON_THROW_ON_ERROR),
        'tree_hash' => 'seed-extra-hash',
        'tree' => json_encode(branchManagerTree($title), JSON_THROW_ON_ERROR),
        'recorded_at' => $recordedAt,
        'imported_at' => $recordedAt,
        'created_at' => $recordedAt,
        'updated_at' => $recordedAt,
    ]);

    return $revisionId;
}

/**
 * @return array<string, mixed>
 */
function branchManagerTree(string $title): array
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
                            'updatedAt' => '2026-06-03T12:00:00.000Z',
                            'blocks' => [
                                [
                                    'id' => 'hero',
                                    'module' => 'marketing-demo',
                                    'type' => 'hero-spotlight',
                                    'props' => ['title' => $title],
                                ],
                            ],
                        ],
                    ],
                ],
                'settings' => ['page' => ['name' => 'Home', 'path' => '/']],
                'resources' => [],
                'seo' => ['page' => ['title' => $title]],
            ],
        ],
        'site' => ['regions' => [], 'settings' => []],
    ];
}

/**
 * @return array<string, mixed>
 */
function branchManagerActor(
    string $id = 'branch-manager-spec',
    string $label = 'Branch Manager Spec',
): array {
    return [
        'id' => $id,
        'type' => 'test',
        'label' => $label,
    ];
}

function insertImportedVisibleBranchEvent(
    string $profileId,
    string $branchName,
    string $sourceRevisionId,
    string $recordedAt = '2026-06-03 12:00:00.000000',
): void {
    $eventId = (string) Str::uuid7();
    $appendOrder = nextAppendOrder();
    $aggregateVersion = profileEventCount($profileId) + 1;

    DB::table(EventStore::TABLE)->insert([
        'event_id' => $eventId,
        'append_order' => $appendOrder,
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
                'key' => 'branch-manager-imported',
                'name' => 'Branch Manager Imported',
                'status' => 'draft',
                'active_branch' => 'main',
                'main_branch_locked' => false,
                'source' => ['type' => 'blank'],
                'meta' => [],
            ],
            'branchName' => $branchName,
            'branchState' => ProfileBranchImported::STATE_DRAFT,
            'headRevisionId' => $sourceRevisionId,
            'createdFromRevisionId' => $sourceRevisionId,
            'isMain' => false,
            'isLocked' => true,
            'directWritePolicy' => 'deny',
            'createdBy' => branchManagerActor(),
            'meta' => ['source' => 'legacy'],
            'treeHash' => 'legacy-branch-hash',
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

    DB::table('photon_event_write_guards')->insert([
        'event_id' => $eventId,
        'append_order' => $appendOrder,
        'bumps_aggregate_version' => true,
        'guard_aggregate_type' => ProfileAggregate::TYPE,
        'guard_aggregate_id' => $profileId,
        'guard_aggregate_version' => $aggregateVersion,
        'created_at' => $recordedAt,
        'updated_at' => $recordedAt,
    ]);
}

function nextAppendOrder(): int
{
    $appendOrder = DB::table(EventStore::TABLE)->max('append_order');

    return is_numeric($appendOrder) ? ((int) $appendOrder) + 1 : 1;
}

function profileEventCount(string $profileId): int
{
    return DB::table(EventStore::TABLE)
        ->where('aggregate_type', ProfileAggregate::TYPE)
        ->where('aggregate_id', $profileId)
        ->count();
}

/**
 * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
 * @return list<array{query: string, bindings: array<int, mixed>}>
 */
function projectedBranchLookupQueries(array $queries, string $profileId, string $branchName): array
{
    return collect($queries)
        ->filter(function (array $query) use ($profileId, $branchName): bool {
            $sql = strtolower($query['query']);

            return str_contains($sql, 'from "photon_profile_branches"')
                && str_contains($sql, 'limit 1')
                && ! str_contains($sql, 'exists')
                && in_array($profileId, $query['bindings'], true)
                && in_array($branchName, $query['bindings'], true);
        })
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
function branchHydrationQueries(array $queries): array
{
    return collect($queries)
        ->filter(function (array $query): bool {
            $sql = strtolower($query['query']);

            return str_contains($sql, 'from "photon_profile_branches"')
                && str_contains($sql, 'order by "is_main" desc')
                && str_contains($sql, '"name" asc');
        })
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
function importedBranchHydrationQueries(array $queries): array
{
    return collect($queries)
        ->filter(function (array $query): bool {
            $sql = strtolower($query['query']);

            return str_contains($sql, 'from "photon_events" as "imported_branches"')
                && str_contains($sql, 'latest_imported_branches');
        })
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
function narrowRevisionLookupQueries(array $queries, string $profileId, string $revisionId): array
{
    return collect($queries)
        ->filter(function (array $query) use ($profileId, $revisionId): bool {
            $sql = strtolower($query['query']);

            return str_contains($sql, 'select "id" from "photon_profile_revision_views"')
                && str_contains($sql, 'limit 1')
                && in_array($profileId, $query['bindings'], true)
                && in_array($revisionId, $query['bindings'], true);
        })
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
function wideRevisionHydrationQueries(array $queries): array
{
    return collect($queries)
        ->filter(function (array $query): bool {
            $sql = strtolower($query['query']);

            return str_contains($sql, 'select * from "photon_profile_revision_views"');
        })
        ->map(static fn (array $query): array => [
            'query' => strtolower($query['query']),
            'bindings' => $query['bindings'],
        ])
        ->values()
        ->all();
}
