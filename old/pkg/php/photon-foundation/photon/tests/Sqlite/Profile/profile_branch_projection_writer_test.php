<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Profile\Branches\DbProfileBranchProjectionStore;
use Init\Photon\Profile\Branches\ProfileBranchProjectionWriter;

it('inserts non-main branches with one guarded statement on sqlite and fails closed on duplicate projected names', function (): void {
    expect(DB::connection()->getDriverName())->toBe('sqlite');

    $writer = app(ProfileBranchProjectionWriter::class);
    expect($writer)->toBeInstanceOf(DbProfileBranchProjectionStore::class);

    $profileId = (string) Str::uuid7();
    $mainRevisionId = (string) Str::uuid7();
    $firstDraftRevisionId = (string) Str::uuid7();
    $replayedDraftRevisionId = (string) Str::uuid7();
    $actor = ['id' => 'sqlite-writer-test', 'type' => 'test', 'label' => 'SQLite Writer Test'];

    seedSqliteProjectedMainBranch(
        profileId: $profileId,
        revisionId: $mainRevisionId,
        actor: $actor,
    );

    ['result' => $firstResult, 'queries' => $firstQueries] = captureSqliteBranchProjectionQueries(
        static fn (): bool => $writer->upsertNonMainBranch(
            profileId: $profileId,
            name: 'draft',
            headRevisionId: $firstDraftRevisionId,
            createdFromRevisionId: $mainRevisionId,
            actor: $actor,
            ts: '2026-06-03 12:00:00.000000',
        ),
    );

    ['result' => $secondResult, 'queries' => $secondQueries] = captureSqliteBranchProjectionQueries(
        static fn (): bool => $writer->upsertNonMainBranch(
            profileId: $profileId,
            name: 'draft',
            headRevisionId: $replayedDraftRevisionId,
            createdFromRevisionId: $mainRevisionId,
            actor: ['id' => 'ignored-replay-actor'],
            ts: '2026-06-03 12:01:00.000000',
        ),
    );

    $draftBranch = DB::table('photon_profile_branches')
        ->where('profile_id', $profileId)
        ->where('name', 'draft')
        ->first();

    expect($firstResult)->toBeTrue()
        ->and($secondResult)->toBeFalse()
        ->and(sqliteBranchProjectionQueries($firstQueries))->toHaveCount(1)
        ->and(sqliteBranchProjectionQueries($firstQueries)[0]['query'])->toContain('insert into photon_profile_branches')
        ->and(sqliteBranchProjectionQueries($firstQueries)[0]['query'])->toContain('on conflict')
        ->and(sqliteBranchProjectionQueries($secondQueries))->toHaveCount(1)
        ->and(sqliteBranchProjectionQueries($secondQueries)[0]['query'])->toContain('insert into photon_profile_branches')
        ->and(sqliteBranchProjectionQueries($secondQueries)[0]['query'])->toContain('on conflict')
        ->and(DB::table('photon_profile_branches')->where('profile_id', $profileId)->count())->toBe(2)
        ->and($draftBranch)->not->toBeNull()
        ->and((string) $draftBranch->head_revision_id)->toBe($firstDraftRevisionId)
        ->and((string) $draftBranch->created_from_revision_id)->toBe($mainRevisionId)
        ->and((bool) $draftBranch->is_main)->toBeFalse()
        ->and((bool) $draftBranch->is_locked)->toBeFalse()
        ->and((string) $draftBranch->direct_write_policy)->toBe('allowed')
        ->and(json_decode((string) $draftBranch->created_by, true, flags: JSON_THROW_ON_ERROR))->toBe($actor);
});

it('rejects reserved main branch names case insensitively without touching the canonical main row on sqlite', function (string $branchName): void {
    expect(DB::connection()->getDriverName())->toBe('sqlite');

    $writer = app(ProfileBranchProjectionWriter::class);
    expect($writer)->toBeInstanceOf(DbProfileBranchProjectionStore::class);

    $profileId = (string) Str::uuid7();
    $mainRevisionId = (string) Str::uuid7();
    $actor = ['id' => 'sqlite-writer-owner', 'type' => 'test', 'label' => 'SQLite Writer Owner'];

    seedSqliteProjectedMainBranch(
        profileId: $profileId,
        revisionId: $mainRevisionId,
        actor: $actor,
        isLocked: true,
        directWritePolicy: 'forbidden',
    );

    ['result' => $result, 'queries' => $queries] = captureSqliteBranchProjectionQueries(
        static fn (): bool => $writer->upsertNonMainBranch(
            profileId: $profileId,
            name: $branchName,
            headRevisionId: (string) Str::uuid7(),
            createdFromRevisionId: $mainRevisionId,
            actor: ['id' => 'attacker'],
            ts: '2026-06-03 12:02:00.000000',
        ),
    );

    $mainBranch = DB::table('photon_profile_branches')
        ->where('profile_id', $profileId)
        ->where('name', 'main')
        ->first();

    expect($result)->toBeFalse()
        ->and(sqliteBranchProjectionQueries($queries))->toHaveCount(0)
        ->and(DB::table('photon_profile_branches')->where('profile_id', $profileId)->count())->toBe(1)
        ->and($mainBranch)->not->toBeNull()
        ->and((string) $mainBranch->head_revision_id)->toBe($mainRevisionId)
        ->and((string) $mainBranch->created_from_revision_id)->toBe($mainRevisionId)
        ->and((bool) $mainBranch->is_main)->toBeTrue()
        ->and((bool) $mainBranch->is_locked)->toBeTrue()
        ->and((string) $mainBranch->direct_write_policy)->toBe('forbidden')
        ->and(json_decode((string) $mainBranch->created_by, true, flags: JSON_THROW_ON_ERROR))->toBe($actor);
})->with(['main', 'Main', 'MAIN']);

it('fails closed for unsupported drivers before any projection read or write path is attempted', function (): void {
    $originalFacadeRoot = DB::getFacadeRoot();

    $dbManager = Mockery::mock($originalFacadeRoot);
    $connection = Mockery::mock();

    $dbManager->shouldReceive('connection')
        ->once()
        ->withNoArgs()
        ->andReturn($connection);
    $connection->shouldReceive('getDriverName')
        ->once()
        ->andReturn('mysql');
    $dbManager->shouldReceive('affectingStatement')->never();
    $dbManager->shouldReceive('table')->never();

    DB::swap($dbManager);

    try {
        app(DbProfileBranchProjectionStore::class)->upsertNonMainBranch(
            profileId: (string) Str::uuid7(),
            name: 'draft',
            headRevisionId: (string) Str::uuid7(),
            createdFromRevisionId: (string) Str::uuid7(),
            actor: ['id' => 'unsupported-driver-test'],
            ts: '2026-06-03 12:03:00.000000',
        );

        $this->fail('Expected unsupported driver to throw before any projection read or write path was attempted.');
    } catch (LogicException $exception) {
        expect($exception->getMessage())
            ->toBe('DbProfileBranchProjectionStore::upsertNonMainBranch() supports only [pgsql, sqlite]; driver "mysql" is not supported.');
    } finally {
        DB::swap($originalFacadeRoot);
    }
});

it('rejects reserved main branch names with surrounding unicode whitespace without touching the canonical main row on sqlite', function (string $branchName): void {
    expect(DB::connection()->getDriverName())->toBe('sqlite');

    $writer = app(ProfileBranchProjectionWriter::class);
    expect($writer)->toBeInstanceOf(DbProfileBranchProjectionStore::class);

    $profileId = (string) Str::uuid7();
    $mainRevisionId = (string) Str::uuid7();
    $actor = ['id' => 'sqlite-writer-owner-whitespace', 'type' => 'test', 'label' => 'SQLite Writer Owner'];

    seedSqliteProjectedMainBranch(
        profileId: $profileId,
        revisionId: $mainRevisionId,
        actor: $actor,
        isLocked: true,
        directWritePolicy: 'forbidden',
    );

    ['result' => $result, 'queries' => $queries] = captureSqliteBranchProjectionQueries(
        static fn (): bool => $writer->upsertNonMainBranch(
            profileId: $profileId,
            name: $branchName,
            headRevisionId: (string) Str::uuid7(),
            createdFromRevisionId: $mainRevisionId,
            actor: ['id' => 'attacker'],
            ts: '2026-06-03 12:04:00.000000',
        ),
    );

    $mainBranch = DB::table('photon_profile_branches')
        ->where('profile_id', $profileId)
        ->where('name', 'main')
        ->first();

    expect($result)->toBeFalse()
        ->and(sqliteBranchProjectionQueries($queries))->toHaveCount(0)
        ->and(DB::table('photon_profile_branches')->where('profile_id', $profileId)->count())->toBe(1)
        ->and($mainBranch)->not->toBeNull()
        ->and((string) $mainBranch->head_revision_id)->toBe($mainRevisionId)
        ->and((string) $mainBranch->created_from_revision_id)->toBe($mainRevisionId)
        ->and((bool) $mainBranch->is_main)->toBeTrue()
        ->and((bool) $mainBranch->is_locked)->toBeTrue()
        ->and((string) $mainBranch->direct_write_policy)->toBe('forbidden')
        ->and(json_decode((string) $mainBranch->created_by, true, flags: JSON_THROW_ON_ERROR))->toBe($actor);
})->with([' main', 'main ', ' MaIn ', "\u{00A0}main", "main\u{00A0}", "\u{1680}MaIn\u{1680}"]);

it('rejects non-ascii confusable branch aliases without touching the canonical main row on sqlite', function (string $branchName): void {
    expect(DB::connection()->getDriverName())->toBe('sqlite');

    $writer = app(ProfileBranchProjectionWriter::class);
    expect($writer)->toBeInstanceOf(DbProfileBranchProjectionStore::class);

    $profileId = (string) Str::uuid7();
    $mainRevisionId = (string) Str::uuid7();
    $actor = ['id' => 'sqlite-writer-owner-confusable', 'type' => 'test', 'label' => 'SQLite Writer Owner'];

    seedSqliteProjectedMainBranch(
        profileId: $profileId,
        revisionId: $mainRevisionId,
        actor: $actor,
        isLocked: true,
        directWritePolicy: 'forbidden',
    );

    ['result' => $result, 'queries' => $queries] = captureSqliteBranchProjectionQueries(
        static fn (): bool => $writer->upsertNonMainBranch(
            profileId: $profileId,
            name: $branchName,
            headRevisionId: (string) Str::uuid7(),
            createdFromRevisionId: $mainRevisionId,
            actor: ['id' => 'attacker'],
            ts: '2026-06-03 12:04:30.000000',
        ),
    );

    $mainBranch = DB::table('photon_profile_branches')
        ->where('profile_id', $profileId)
        ->where('name', 'main')
        ->first();

    expect($result)->toBeFalse()
        ->and(sqliteBranchProjectionQueries($queries))->toHaveCount(0)
        ->and(DB::table('photon_profile_branches')->where('profile_id', $profileId)->count())->toBe(1)
        ->and($mainBranch)->not->toBeNull()
        ->and((string) $mainBranch->head_revision_id)->toBe($mainRevisionId)
        ->and((string) $mainBranch->created_from_revision_id)->toBe($mainRevisionId)
        ->and((bool) $mainBranch->is_main)->toBeTrue()
        ->and((bool) $mainBranch->is_locked)->toBeTrue()
        ->and((string) $mainBranch->direct_write_policy)->toBe('forbidden')
        ->and(json_decode((string) $mainBranch->created_by, true, flags: JSON_THROW_ON_ERROR))->toBe($actor);
})->with(["m\u{0430}in", "draft\u{200B}copy"]);

function seedSqliteProjectedMainBranch(
    string $profileId,
    string $revisionId,
    array $actor,
    bool $isLocked = false,
    string $directWritePolicy = 'allowed',
): void {
    DB::table('photon_profile_branches')->insert([
        'id' => (string) Str::uuid7(),
        'profile_id' => $profileId,
        'name' => 'main',
        'head_revision_id' => $revisionId,
        'created_from_revision_id' => $revisionId,
        'is_main' => true,
        'is_locked' => $isLocked,
        'direct_write_policy' => $directWritePolicy,
        'created_by' => json_encode($actor, JSON_THROW_ON_ERROR),
        'created_at' => '2026-06-03 11:59:00.000000',
        'updated_at' => '2026-06-03 11:59:00.000000',
    ]);
}

/**
 * @param  callable(): bool  $callback
 * @return array{
 *     result: bool,
 *     queries: list<array{query: string, bindings: array<int, mixed>, time?: float}>
 * }
 */
function captureSqliteBranchProjectionQueries(callable $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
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
function sqliteBranchProjectionQueries(array $queries): array
{
    return collect($queries)
        ->filter(static fn (array $query): bool => str_contains(strtolower($query['query']), 'photon_profile_branches'))
        ->map(static fn (array $query): array => [
            'query' => strtolower($query['query']),
            'bindings' => $query['bindings'],
        ])
        ->values()
        ->all();
}
