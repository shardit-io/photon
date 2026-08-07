<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Profile\Aggregates\Profile as ProfileAggregate;
use Init\Photon\Profile\Console\ProfileImportLegacyAuditsCommand;
use Init\Photon\Profile\Console\ProfileImportLegacyBranchesCommand;
use Init\Photon\Profile\Console\ProfileImportLegacyCommand;
use Init\Photon\Profile\Console\ProfileImportLegacyRevisionsCommand;
use Init\Photon\Profile\Events\ProfileAuditImported;
use Init\Photon\Profile\Events\ProfileBranchImported;
use Init\Photon\Profile\Events\ProfileSnapshotImported;
use Init\Photon\Profile\Rebuild\ProfileProjectionRebuildDefinition;
use Init\Photon\Profile\Support\ProfileAuditImporter;
use Init\Photon\Profile\Support\ProfileRevisionImporter;
use Init\Photon\Profiles\Data\WebsiteProfileWorkspace;
use Init\Photon\Profiles\Exceptions\ProfileWorkspaceNotFoundException;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Migration\LegacyImporter;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Operations\Events\OperationCompleted;
use Init\Photon\VersionedState\Operations\Events\OperationProgress;
use Init\Photon\VersionedState\Operations\Events\OperationStarted;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Releases\Events\ReleaseCreated;
use Init\Photon\VersionedState\Releases\Events\ReleasePublished;
use Init\Photon\Workspace\PhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceVersioningBridge;
use Symfony\Component\Console\Output\BufferedOutput;

function seedMigrationProfile(array $overrides = []): string
{
    $profileId = $overrides['id'] ?? (string) Str::uuid7();

    DB::table('photon_profiles')->insert([
        'id' => $profileId,
        'key' => $overrides['key'] ?? 'aurora-migration',
        'name' => $overrides['name'] ?? 'Aurora Migration',
        'status' => $overrides['status'] ?? 'active',
        'active_branch' => $overrides['active_branch'] ?? 'main',
        'main_branch_locked' => $overrides['main_branch_locked'] ?? false,
        'source' => json_encode($overrides['source'] ?? ['type' => 'preset', 'sourceId' => 'starter'], JSON_THROW_ON_ERROR),
        'meta' => json_encode($overrides['meta'] ?? ['region' => 'kz'], JSON_THROW_ON_ERROR),
        'created_at' => $overrides['created_at'] ?? '2026-05-10 09:00:00',
        'updated_at' => $overrides['updated_at'] ?? '2026-05-10 09:00:00',
    ]);

    DB::table('photon_profile_activations')->insert([
        'key' => config('photon.profiles_activation_key', 'public-site'),
        'profile_id' => $profileId,
        'branch_name' => $overrides['active_branch'] ?? 'main',
        'revision_id' => null,
        'actor' => json_encode(['id' => 'u1', 'type' => 'user', 'label' => 'Ada'], JSON_THROW_ON_ERROR),
        'created_at' => $overrides['created_at'] ?? '2026-05-10 09:00:00',
        'updated_at' => $overrides['updated_at'] ?? '2026-05-10 09:00:00',
    ]);

    return $profileId;
}

/**
 * @param  array<string, mixed>  $tree
 * @param  array<string, mixed>  $overrides
 */
function seedMigrationRevision(string $profileId, array $tree, array $overrides = []): string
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
function seedMigrationBranch(string $profileId, string $name, string $headRevisionId, array $overrides = []): string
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

/**
 * @param  array<string, mixed>  $overrides
 */
function seedMigrationAudit(?string $profileId, string $event, array $overrides = []): string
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
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>
 */
function comparableWorkspacePayload(array $payload): array
{
    $profiles = array_map(static fn (array $profile): array => [
        'id' => $profile['id'] ?? null,
        'key' => $profile['key'] ?? null,
        'name' => $profile['name'] ?? null,
        'status' => $profile['status'] ?? null,
        'activeBranch' => $profile['activeBranch'] ?? null,
        'source' => $profile['source'] ?? null,
        'branchPolicies' => $profile['branchPolicies'] ?? null,
    ], $payload['profiles'] ?? []);

    $history = array_map(static fn (array $revision): array => [
        'id' => $revision['id'] ?? null,
        'branchName' => $revision['branchName'] ?? null,
        'parents' => $revision['parents'] ?? null,
        'message' => $revision['message'] ?? null,
        'actor' => $revision['actor'] ?? null,
        'changeSummary' => $revision['changeSummary'] ?? null,
    ], $payload['history'] ?? []);

    $branches = array_map(static fn (array $branch): array => [
        'id' => $branch['id'] ?? null,
        'name' => $branch['name'] ?? null,
        'headRevisionId' => $branch['headRevisionId'] ?? null,
        'createdFromRevisionId' => $branch['createdFromRevisionId'] ?? null,
        'isMain' => $branch['isMain'] ?? null,
        'isLocked' => $branch['isLocked'] ?? null,
        'directWritePolicy' => $branch['directWritePolicy'] ?? null,
    ], $payload['branches'] ?? []);

    return [
        'activeWorkspace' => $payload['activeWorkspace'] ?? null,
        'workspace' => $payload['workspace'] ?? null,
        'profiles' => $profiles,
        'profile' => [
            'id' => $payload['profile']['id'] ?? null,
            'key' => $payload['profile']['key'] ?? null,
            'name' => $payload['profile']['name'] ?? null,
            'status' => $payload['profile']['status'] ?? null,
            'activeBranch' => $payload['profile']['activeBranch'] ?? null,
            'source' => $payload['profile']['source'] ?? null,
            'branchPolicies' => $payload['profile']['branchPolicies'] ?? null,
        ],
        'branch' => [
            'id' => $payload['branch']['id'] ?? null,
            'name' => $payload['branch']['name'] ?? null,
            'headRevisionId' => $payload['branch']['headRevisionId'] ?? null,
            'createdFromRevisionId' => $payload['branch']['createdFromRevisionId'] ?? null,
            'isMain' => $payload['branch']['isMain'] ?? null,
            'isLocked' => $payload['branch']['isLocked'] ?? null,
            'directWritePolicy' => $payload['branch']['directWritePolicy'] ?? null,
        ],
        'revision' => [
            'id' => $payload['revision']['id'] ?? null,
            'branchName' => $payload['revision']['branchName'] ?? null,
            'parents' => $payload['revision']['parents'] ?? null,
            'message' => $payload['revision']['message'] ?? null,
            'actor' => $payload['revision']['actor'] ?? null,
            'changeSummary' => $payload['revision']['changeSummary'] ?? null,
        ],
        'snapshot' => $payload['snapshot'] ?? [],
        'history' => $history,
        'branches' => $branches,
        'branchPolicy' => $payload['branchPolicy'] ?? null,
        'currentPresetId' => $payload['currentPresetId'] ?? null,
        'capabilities' => $payload['capabilities'] ?? null,
    ];
}

/**
 * @param  array<string, mixed>  $parameters
 * @return array{code:int,output:string}
 */
function runJsonArtisanCommand(string $command, array $parameters = []): array
{
    $output = new BufferedOutput;
    $code = app(Kernel::class)->call($command, $parameters, $output);

    return [
        'code' => $code,
        'output' => $output->fetch(),
    ];
}

/**
 * @param  array<string, mixed>  $parameters
 * @return array{code:int,output:string}
 */
function runProfileImportLegacy(array $parameters = []): array
{
    return runJsonArtisanCommand('profile:import-legacy', $parameters);
}

/**
 * @param  array<string, mixed>  $payload
 * @return Closure(): void
 */
function interceptConsoleCommand(string $interceptedCommand, int $exitCode, array $payload): Closure
{
    $kernel = app(Kernel::class);

    app()->instance(Kernel::class, new class($kernel, $interceptedCommand, $exitCode, $payload) implements Kernel
    {
        /**
         * @param  array<string, mixed>  $payload
         */
        public function __construct(
            private readonly Kernel $inner,
            private readonly string $interceptedCommand,
            private readonly int $exitCode,
            private readonly array $payload,
        ) {}

        public function bootstrap()
        {
            $this->inner->bootstrap();
        }

        public function handle($input, $output = null)
        {
            return $this->inner->handle($input, $output);
        }

        public function call($command, array $parameters = [], $outputBuffer = null)
        {
            if ($command === $this->interceptedCommand) {
                if ($outputBuffer !== null) {
                    $outputBuffer->write(json_encode($this->payload, JSON_THROW_ON_ERROR));
                }

                return $this->exitCode;
            }

            return $this->inner->call($command, $parameters, $outputBuffer);
        }

        public function queue($command, array $parameters = [])
        {
            return $this->inner->queue($command, $parameters);
        }

        public function all()
        {
            return $this->inner->all();
        }

        public function output()
        {
            return $this->inner->output();
        }

        public function terminate($input, $status)
        {
            $this->inner->terminate($input, $status);
        }
    });

    return static function () use ($kernel): void {
        app()->instance(Kernel::class, $kernel);
    };
}

/**
 * @param  Closure(Kernel, string, array<string, mixed>, mixed): int  $handler
 * @return Closure(): void
 */
function interceptConsoleCommandAround(string $interceptedCommand, Closure $handler): Closure
{
    $kernel = app(Kernel::class);

    app()->instance(Kernel::class, new class($kernel, $interceptedCommand, $handler) implements Kernel
    {
        /**
         * @param  Closure(Kernel, string, array<string, mixed>, mixed): int  $handler
         */
        public function __construct(
            private readonly Kernel $inner,
            private readonly string $interceptedCommand,
            private readonly Closure $handler,
        ) {}

        public function bootstrap()
        {
            $this->inner->bootstrap();
        }

        public function handle($input, $output = null)
        {
            return $this->inner->handle($input, $output);
        }

        public function call($command, array $parameters = [], $outputBuffer = null)
        {
            if ($command === $this->interceptedCommand) {
                return ($this->handler)($this->inner, $command, $parameters, $outputBuffer);
            }

            return $this->inner->call($command, $parameters, $outputBuffer);
        }

        public function queue($command, array $parameters = [])
        {
            return $this->inner->queue($command, $parameters);
        }

        public function all()
        {
            return $this->inner->all();
        }

        public function output()
        {
            return $this->inner->output();
        }

        public function terminate($input, $status)
        {
            $this->inner->terminate($input, $status);
        }
    });

    return static function () use ($kernel): void {
        app()->instance(Kernel::class, $kernel);
    };
}

/**
 * @return array<string, mixed>
 */
function decodeProfileImportOutput(string $output): array
{
    $decoded = json_decode(trim($output), true);

    expect($decoded)->toBeArray();

    /** @var array<string, mixed> $decoded */
    return $decoded;
}

/**
 * @param  list<mixed>  $bindings
 */
function explainQueryPlan(string $sql, array $bindings = []): string
{
    $rows = DB::select('EXPLAIN '.$sql, $bindings);

    return collect($rows)
        ->map(static fn (object $row): string => (string) array_values((array) $row)[0])
        ->implode("\n");
}

/**
 * @param  list<mixed>  $bindings
 */
function explainAnalyzeQueryPlan(string $sql, array $bindings = []): string
{
    $rows = DB::select('EXPLAIN (ANALYZE, BUFFERS) '.$sql, $bindings);

    return collect($rows)
        ->map(static fn (object $row): string => (string) array_values((array) $row)[0])
        ->implode("\n");
}

/**
 * @param  array<string, mixed>  $payload
 * @param  array<string, int>  $counts
 */
function expectProfileImportStage(array $payload, string $stage, array $counts, ?string $command = null, ?string $runtime = null): void
{
    expect($payload['stages'][$stage] ?? null)->toBeArray();

    if ($command !== null) {
        expect($payload['stages'][$stage]['command'] ?? null)->toBe($command);
    }

    if ($runtime !== null) {
        expect($payload['stages'][$stage]['runtime'] ?? null)->toBe($runtime);
    }

    expect($payload['stages'][$stage]['status'] ?? null)->toBe('completed');

    foreach ($counts as $key => $value) {
        expect($payload['stages'][$stage]['counts'][$key] ?? null)->toBe($value);
    }
}

/**
 * @param  \Illuminate\Support\Collection<int, array{query:string, bindings:array<int, mixed>}>  $queries
 * @return list<array{query:string, bindings:array<int, mixed>}>
 */
function legacyImportDuplicateLookupQueries($queries): array
{
    return $queries
        ->filter(static function (array $entry): bool {
            $query = $entry['query'];

            if (! str_contains($query, 'select') || ! str_contains($query, 'photon_events')) {
                return false;
            }

            return preg_match(
                '/select .*event_id.* from .*photon_events.* where .*event_id.* in \(/',
                $query,
            ) === 1;
        })
        ->values()
        ->all();
}

/**
 * @return Closure(string, string): void
 */
function mutateLegacyRevisionStructuredJson(string $field, mixed $value): Closure
{
    return static function (string $profileId, string $revisionId) use ($field, $value): void {
        $encoded = $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR);

        match ($field) {
            'tree', 'parents', 'actor', 'change_summary' => DB::table('photon_profile_revisions')
                ->where('id', $revisionId)
                ->update([$field => $encoded]),
            'profile_source' => DB::table('photon_profiles')
                ->where('id', $profileId)
                ->update(['source' => $encoded]),
            'profile_meta' => DB::table('photon_profiles')
                ->where('id', $profileId)
                ->update(['meta' => $encoded]),
            default => throw new LogicException(sprintf('Unsupported legacy revision structured JSON field [%s].', $field)),
        };
    };
}

/**
 * @return Closure(string): void
 */
function mutateLegacyAuditStructuredJson(string $field, mixed $value): Closure
{
    return static function (string $auditId) use ($field, $value): void {
        $encoded = $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR);

        match ($field) {
            'actor', 'payload' => DB::table('photon_profile_audits')
                ->where('id', $auditId)
                ->update([$field => $encoded]),
            default => throw new LogicException(sprintf('Unsupported legacy audit structured JSON field [%s].', $field)),
        };
    };
}

dataset('invalid revision structured json fields', [
    'tree scalar' => [
        'field' => 'tree',
        'mutate' => mutateLegacyRevisionStructuredJson('tree', 'spoofed-tree'),
    ],
    'profile_source scalar' => [
        'field' => 'profile_source',
        'mutate' => mutateLegacyRevisionStructuredJson('profile_source', 'spoofed-source'),
    ],
    'profile_meta scalar' => [
        'field' => 'profile_meta',
        'mutate' => mutateLegacyRevisionStructuredJson('profile_meta', 1),
    ],
    'parents scalar' => [
        'field' => 'parents',
        'mutate' => mutateLegacyRevisionStructuredJson('parents', 'spoofed-parent'),
    ],
    'actor scalar' => [
        'field' => 'actor',
        'mutate' => mutateLegacyRevisionStructuredJson('actor', 'spoofed-actor'),
    ],
    'change_summary scalar' => [
        'field' => 'change_summary',
        'mutate' => mutateLegacyRevisionStructuredJson('change_summary', 'spoofed-change-summary'),
    ],
    'profile_source null' => [
        'field' => 'profile_source',
        'mutate' => mutateLegacyRevisionStructuredJson('profile_source', null),
    ],
    'profile_meta null' => [
        'field' => 'profile_meta',
        'mutate' => mutateLegacyRevisionStructuredJson('profile_meta', null),
    ],
    'parents null' => [
        'field' => 'parents',
        'mutate' => mutateLegacyRevisionStructuredJson('parents', null),
    ],
    'actor null' => [
        'field' => 'actor',
        'mutate' => mutateLegacyRevisionStructuredJson('actor', null),
    ],
    'change_summary null' => [
        'field' => 'change_summary',
        'mutate' => mutateLegacyRevisionStructuredJson('change_summary', null),
    ],
]);

dataset('null revision structured json fields', [
    'profile_source null' => [
        'field' => 'profile_source',
        'mutate' => mutateLegacyRevisionStructuredJson('profile_source', null),
    ],
    'profile_meta null' => [
        'field' => 'profile_meta',
        'mutate' => mutateLegacyRevisionStructuredJson('profile_meta', null),
    ],
    'parents null' => [
        'field' => 'parents',
        'mutate' => mutateLegacyRevisionStructuredJson('parents', null),
    ],
    'actor null' => [
        'field' => 'actor',
        'mutate' => mutateLegacyRevisionStructuredJson('actor', null),
    ],
    'change_summary null' => [
        'field' => 'change_summary',
        'mutate' => mutateLegacyRevisionStructuredJson('change_summary', null),
    ],
]);

dataset('invalid audit structured json fields', [
    'actor scalar' => [
        'field' => 'actor',
        'mutate' => mutateLegacyAuditStructuredJson('actor', 'spoofed-actor'),
    ],
    'payload scalar' => [
        'field' => 'payload',
        'mutate' => mutateLegacyAuditStructuredJson('payload', 'spoofed-payload'),
    ],
    'actor null' => [
        'field' => 'actor',
        'mutate' => mutateLegacyAuditStructuredJson('actor', null),
    ],
    'payload null' => [
        'field' => 'payload',
        'mutate' => mutateLegacyAuditStructuredJson('payload', null),
    ],
]);

dataset('null audit structured json fields', [
    'actor null' => [
        'field' => 'actor',
        'mutate' => mutateLegacyAuditStructuredJson('actor', null),
    ],
    'payload null' => [
        'field' => 'payload',
        'mutate' => mutateLegacyAuditStructuredJson('payload', null),
    ],
]);

it('orchestrates revision migration through the hidden rail stage and preserves duplicate-safe wrappers', function (): void {
    expect(app(Kernel::class)->all()['profile:import-legacy'] ?? null)
        ->toBeInstanceOf(ProfileImportLegacyCommand::class);
    expect(app(Kernel::class)->all()['profile:import-legacy:revisions'] ?? null)
        ->toBeInstanceOf(ProfileImportLegacyRevisionsCommand::class)
        ->toBeInstanceOf(LegacyImporter::class);
    expect(app(Kernel::class)->all()['profile:import-legacy:branches'] ?? null)
        ->toBeInstanceOf(ProfileImportLegacyBranchesCommand::class)
        ->toBeInstanceOf(LegacyImporter::class);
    expect(app(Kernel::class)->all()['profile:import-legacy:audits'] ?? null)
        ->toBeInstanceOf(ProfileImportLegacyAuditsCommand::class)
        ->toBeInstanceOf(LegacyImporter::class);

    $profileId = seedMigrationProfile([
        'key' => 'aurora-revisions-json',
        'name' => 'Aurora Revisions Json',
    ]);
    seedMigrationRevision($profileId, [
        'pages' => [
            'home' => [
                'document' => ['name' => 'Home'],
            ],
        ],
    ]);

    $stageRun = runJsonArtisanCommand('profile:import-legacy:revisions', [
        '--json' => true,
    ]);

    expect($stageRun['code'])->toBe(0);

    $stagePayload = decodeProfileImportOutput($stageRun['output']);

    expect($stagePayload['status'] ?? null)->toBe('completed')
        ->and($stagePayload['operationId'] ?? null)->toBeString()
        ->and($stagePayload['progressDetail']['stage'] ?? null)->toBe('revisions')
        ->and($stagePayload['progressDetail']['source']['legacySource'] ?? null)->toBe('profile_revisions')
        ->and($stagePayload['progressDetail']['watermark']['id'] ?? null)->toBeString()
        ->and($stagePayload['counts']['imported'] ?? null)->toBe(1)
        ->and($stagePayload['counts']['failed'] ?? null)->toBe(0)
        ->and($stagePayload['counts']['processed'] ?? null)->toBe(1);

    expect(app(ProfileRevisionImporter::class)->importRevisions())->toBe([
        'imported' => 0,
        'skipped' => 1,
    ]);

    $publicRun = runProfileImportLegacy([
        '--revisions' => true,
        '--json' => true,
    ]);

    expect($publicRun['code'])->toBe(0);

    $publicPayload = decodeProfileImportOutput($publicRun['output']);

    expect($publicPayload['status'] ?? null)->toBe('completed')
        ->and($publicPayload['stages']['revisions']['operationId'] ?? null)->toBeString()
        ->and($publicPayload['stages']['revisions']['operationId'] ?? '')->not->toBe('')
        ->and($publicPayload['stages']['revisions']['progressDetail']['stage'] ?? null)->toBe('revisions')
        ->and($publicPayload['stages']['revisions']['runs'] ?? [])->toHaveCount(1);
    expectProfileImportStage($publicPayload, 'revisions', [
        'imported' => 0,
        'skipped' => 1,
        'failed' => 0,
        'processed' => 1,
    ], command: 'profile:import-legacy:revisions');
});

it('prefilters duplicate-only revision reruns before append attempts or per-row duplicate existence probes', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-revisions-hot-path',
        'name' => 'Aurora Revisions Hot Path',
    ]);

    foreach (range(1, 25) as $index) {
        seedMigrationRevision($profileId, [
            'pages' => [
                'home' => [
                    'document' => ['name' => 'Revision '.$index],
                ],
            ],
        ], [
            'created_at' => sprintf('2026-05-10 10:%02d:00', $index),
            'message' => 'Revision '.$index,
        ]);
    }

    expect(runJsonArtisanCommand('profile:import-legacy:revisions', [
        '--json' => true,
    ])['code'])->toBe(0);

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $rerun = runJsonArtisanCommand('profile:import-legacy:revisions', [
            '--json' => true,
        ]);
    } finally {
        $queries = collect(DB::getQueryLog())
            ->map(static fn (array $entry): array => [
                'query' => strtolower(trim(preg_replace('/\s+/', ' ', (string) ($entry['query'] ?? '')) ?? (string) ($entry['query'] ?? ''))),
                'bindings' => $entry['bindings'] ?? [],
            ]);
    }

    expect($rerun['code'])->toBe(0);

    $payload = decodeProfileImportOutput($rerun['output']);

    expect($payload['status'] ?? null)->toBe('completed')
        ->and($payload['progressDetail']['stage'] ?? null)->toBe('revisions')
        ->and($payload['counts']['imported'] ?? null)->toBe(0)
        ->and($payload['counts']['skipped'] ?? null)->toBe(25)
        ->and($payload['counts']['failed'] ?? null)->toBe(0)
        ->and($payload['counts']['processed'] ?? null)->toBe(25);

    expect($queries->filter(static fn (array $entry): bool => str_contains($entry['query'], 'select exists') && str_contains($entry['query'], 'photon_events'))->values()->all())
        ->toBe([]);
    expect($queries->filter(static fn (array $entry): bool => str_contains($entry['query'], 'insert into') && str_contains($entry['query'], 'photon_events') && collect($entry['bindings'])->contains(static fn (mixed $binding): bool => $binding === ProfileSnapshotImported::class))->values()->all())
        ->toBe([]);
});

it('imports audit rows through the hidden joined-source rail without per-row profile existence probes', function (): void {
    expect(app(Kernel::class)->all()['profile:import-legacy:audits'] ?? null)
        ->toBeInstanceOf(ProfileImportLegacyAuditsCommand::class)
        ->toBeInstanceOf(LegacyImporter::class);

    $profileId = seedMigrationProfile([
        'key' => 'aurora-audits-joined-source',
        'name' => 'Aurora Audits Joined Source',
    ]);

    foreach (range(1, 25) as $index) {
        seedMigrationAudit($profileId, 'profile.audit.joined-source', [
            'created_at' => sprintf('2026-05-10 12:%02d:00', $index),
            'payload' => ['index' => $index],
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $result = runJsonArtisanCommand('profile:import-legacy:audits', [
            '--json' => true,
        ]);
    } finally {
        $queries = collect(DB::getQueryLog())
            ->pluck('query')
            ->map(static fn (mixed $query): string => strtolower(trim(preg_replace('/\s+/', ' ', (string) $query) ?? (string) $query)));
    }

    expect($result['code'])->toBe(0);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('completed')
        ->and($payload['progressDetail']['stage'] ?? null)->toBe('audits')
        ->and($payload['counts']['imported'] ?? null)->toBe(25)
        ->and($payload['counts']['failed'] ?? null)->toBe(0);

    expect($queries->filter(static fn (string $query): bool => str_contains($query, 'select exists') && str_contains($query, 'photon_profiles'))->values()->all())
        ->toBe([]);

    $publicResult = runProfileImportLegacy([
        '--audits' => true,
        '--json' => true,
    ]);

    expect($publicResult['code'])->toBe(0);

    $publicPayload = decodeProfileImportOutput($publicResult['output']);

    expectProfileImportStage($publicPayload, 'audits', [
        'imported' => 0,
        'skipped' => 25,
        'failed' => 0,
        'processed' => 25,
    ], command: 'profile:import-legacy:audits');

    expect(app(ProfileAuditImporter::class)->importAudits())->toBe([
        'imported' => 0,
        'skipped' => 25,
    ]);
});

it('prefilters duplicate-only audit reruns before append attempts or per-row duplicate existence probes', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-audits-hot-path',
        'name' => 'Aurora Audits Hot Path',
    ]);

    foreach (range(1, 25) as $index) {
        seedMigrationAudit($profileId, 'profile.audit.hot-path', [
            'created_at' => sprintf('2026-05-10 12:%02d:00', $index),
            'payload' => ['index' => $index],
        ]);
    }

    expect(runJsonArtisanCommand('profile:import-legacy:audits', [
        '--json' => true,
    ])['code'])->toBe(0);

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $rerun = runJsonArtisanCommand('profile:import-legacy:audits', [
            '--json' => true,
        ]);
    } finally {
        $queries = collect(DB::getQueryLog())
            ->map(static fn (array $entry): array => [
                'query' => strtolower(trim(preg_replace('/\s+/', ' ', (string) ($entry['query'] ?? '')) ?? (string) ($entry['query'] ?? ''))),
                'bindings' => $entry['bindings'] ?? [],
            ]);
    }

    expect($rerun['code'])->toBe(0);

    $payload = decodeProfileImportOutput($rerun['output']);

    expect($payload['status'] ?? null)->toBe('completed')
        ->and($payload['progressDetail']['stage'] ?? null)->toBe('audits')
        ->and($payload['counts']['imported'] ?? null)->toBe(0)
        ->and($payload['counts']['skipped'] ?? null)->toBe(25)
        ->and($payload['counts']['failed'] ?? null)->toBe(0)
        ->and($payload['counts']['processed'] ?? null)->toBe(25);

    expect($queries->filter(static fn (array $entry): bool => str_contains($entry['query'], 'select exists') && str_contains($entry['query'], 'photon_events'))->values()->all())
        ->toBe([]);
    expect($queries->filter(static fn (array $entry): bool => str_contains($entry['query'], 'insert into') && str_contains($entry['query'], 'photon_events') && collect($entry['bindings'])->contains(static fn (mixed $binding): bool => $binding === ProfileAuditImported::class))->values()->all())
        ->toBe([]);
});

it('orchestrates branch migration through the hidden rail stage and persists branch operation progress', function (): void {
    expect(app(Kernel::class)->all()['profile:import-legacy:branches'] ?? null)
        ->toBeInstanceOf(ProfileImportLegacyBranchesCommand::class)
        ->toBeInstanceOf(LegacyImporter::class);

    $profileId = seedMigrationProfile([
        'key' => 'aurora-branches-json',
        'name' => 'Aurora Branches Json',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => [
            'home' => [
                'document' => ['name' => 'Home'],
            ],
        ],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);

    $stageRun = runJsonArtisanCommand('profile:import-legacy:branches', [
        '--json' => true,
    ]);

    expect($stageRun['code'])->toBe(0);

    $stagePayload = decodeProfileImportOutput($stageRun['output']);

    expect($stagePayload['status'] ?? null)->toBe('completed')
        ->and($stagePayload['operationId'] ?? null)->toBeString()
        ->and($stagePayload['progressDetail']['stage'] ?? null)->toBe('branches')
        ->and($stagePayload['progressDetail']['source']['legacySource'] ?? null)->toBe('profile_branches')
        ->and($stagePayload['progressDetail']['watermark']['id'] ?? null)->toBeString()
        ->and($stagePayload['counts']['imported'] ?? null)->toBe(1)
        ->and($stagePayload['counts']['failed'] ?? null)->toBe(0)
        ->and($stagePayload['counts']['processed'] ?? null)->toBe(1);

    $branchOperationId = $stagePayload['operationId'];
    expect(DB::table(EventStore::TABLE)
        ->where('aggregate_type', Operation::TYPE)
        ->where('aggregate_id', $branchOperationId)
        ->whereIn('event_type', [
            OperationStarted::class,
            OperationProgress::class,
            OperationCompleted::class,
        ])
        ->count())->toBe(3);

    $publicRun = runProfileImportLegacy([
        '--branches' => true,
        '--json' => true,
    ]);

    expect($publicRun['code'])->toBe(0);

    $publicPayload = decodeProfileImportOutput($publicRun['output']);

    expect($publicPayload['status'] ?? null)->toBe('completed')
        ->and($publicPayload['stages']['branches']['command'] ?? null)->toBe('profile:import-legacy:branches')
        ->and($publicPayload['stages']['branches']['operationId'] ?? null)->toBeString()
        ->and($publicPayload['stages']['branches']['progressDetail']['stage'] ?? null)->toBe('branches')
        ->and($publicPayload['stages']['branches']['progressDetail']['source']['legacySource'] ?? null)->toBe('profile_branches')
        ->and($publicPayload['stages']['branches']['progressDetail']['watermark']['id'] ?? null)->toBeString()
        ->and($publicPayload['stages']['branches']['runs'] ?? [])->toHaveCount(1);
    expectProfileImportStage($publicPayload, 'branches', [
        'imported' => 0,
        'skipped' => 1,
        'failed' => 0,
        'processed' => 1,
    ], command: 'profile:import-legacy:branches');

    expect(DB::table(EventStore::TABLE)
        ->where('operation_id', $stagePayload['operationId'])
        ->whereIn('event_type', [
            ProfileBranchImported::class,
            ReleaseCreated::class,
            ReleasePublished::class,
        ])
        ->count())->toBe(3);
    expect(DB::table(EventStore::TABLE)
        ->whereNull('operation_id')
        ->whereIn('event_type', [
            ProfileBranchImported::class,
            ReleaseCreated::class,
            ReleasePublished::class,
        ])
        ->count())->toBe(0);
});

it('rechecks the live-target barrier before each branch stage invocation in a multi-stage run', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-stage-reentry-guard',
        'name' => 'Aurora Stage Reentry Guard',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => [
            'home' => [
                'document' => ['name' => 'Home'],
            ],
        ],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);

    $restoreKernel = interceptConsoleCommandAround('profile:import-legacy:revisions', function (Kernel $inner, string $command, array $parameters, mixed $outputBuffer): int {
        $exitCode = $inner->call($command, $parameters, $outputBuffer);

        if ($exitCode === 0) {
            DB::table(OperationalGuards::LIVE_TARGETS_TABLE)->updateOrInsert(
                ['projection_type' => ProfileProjectionRebuildDefinition::TYPE],
                [
                    'live_target' => ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET,
                    'updated_at' => '2026-05-10 12:30:00',
                ],
            );
        }

        return $exitCode;
    });

    $collectBranchQueries = static function (): array {
        return collect(DB::getQueryLog())
            ->pluck('query')
            ->map(static fn (mixed $query): string => strtolower(trim(preg_replace('/\s+/', ' ', (string) $query) ?? (string) $query)))
            ->filter(static fn (string $query): bool => str_contains($query, 'photon_profile_branches'))
            ->values()
            ->all();
    };

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $result = runProfileImportLegacy([
            '--revisions' => true,
            '--branches' => true,
            '--json' => true,
        ]);
    } finally {
        $branchQueries = $collectBranchQueries();
        $restoreKernel();
    }

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? '')->toContain('live target')
        ->and($payload['error'] ?? '')->toContain(ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET)
        ->and($branchQueries)->toBe([])
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileSnapshotImported::class)->count())->toBe(1)
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileBranchImported::class)->count())->toBe(0);
});

it('prefilters duplicate-only branch reruns before revision-tree hydration, prior-event payload reads, or release lookups', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-branch-hot-path',
        'name' => 'Aurora Branch Hot Path',
    ]);

    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Main']]],
    ], [
        'branch_name' => 'main',
        'created_at' => '2026-05-10 10:00:00',
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
        'created_at' => '2026-05-10 11:00:00',
    ]);

    foreach (range(1, 250) as $index) {
        $revisionCreatedAt = (new DateTimeImmutable('2026-05-10 10:00:00+00:00'))
            ->modify(sprintf('+%d minutes', $index))
            ->format('Y-m-d H:i:s');
        $branchCreatedAt = (new DateTimeImmutable('2026-05-10 11:00:00+00:00'))
            ->modify(sprintf('+%d minutes', $index))
            ->format('Y-m-d H:i:s');
        $branchUpdatedAt = (new DateTimeImmutable($branchCreatedAt.'+00:00'))
            ->modify('+30 seconds')
            ->format('Y-m-d H:i:s');

        $revisionId = seedMigrationRevision($profileId, [
            'pages' => ['home' => ['document' => ['name' => 'Branch '.$index]]],
        ], [
            'branch_name' => 'branch-'.$index,
            'created_at' => $revisionCreatedAt,
        ]);

        seedMigrationBranch($profileId, 'branch-'.$index, $revisionId, [
            'created_from_revision_id' => $mainRevisionId,
            'created_at' => $branchCreatedAt,
            'updated_at' => $branchUpdatedAt,
            'direct_write_policy' => $index % 2 === 0 ? 'forbidden' : 'allowed',
        ]);
    }

    $firstRun = runProfileImportLegacy([
        '--branches' => true,
        '--json' => true,
    ]);

    expect($firstRun['code'])->toBe(0);

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $rerun = runProfileImportLegacy([
            '--branches' => true,
            '--json' => true,
        ]);
    } finally {
        $queries = collect(DB::getQueryLog())
            ->map(static fn (array $entry): array => [
                'query' => strtolower(trim(preg_replace('/\s+/', ' ', (string) ($entry['query'] ?? '')) ?? (string) ($entry['query'] ?? ''))),
                'bindings' => $entry['bindings'] ?? [],
            ]);
    }

    expect($rerun['code'])->toBe(0);

    $payload = decodeProfileImportOutput($rerun['output']);

    expectProfileImportStage($payload, 'branches', [
        'imported' => 0,
        'skipped' => 251,
        'failed' => 0,
        'processed' => 251,
    ], command: 'profile:import-legacy:branches');

    expect($queries->filter(static fn (array $entry): bool => str_contains($entry['query'], 'select exists') && str_contains($entry['query'], 'photon_events'))->values()->all())
        ->toBe([]);
    expect($queries->filter(static fn (array $entry): bool => str_contains($entry['query'], 'insert into') && str_contains($entry['query'], 'photon_events') && collect($entry['bindings'])->contains(static fn (mixed $binding): bool => in_array($binding, [
        ProfileBranchImported::class,
        ReleaseCreated::class,
        ReleasePublished::class,
    ], true)))->values()->all())
        ->toBe([]);

    $releaseReads = $queries->filter(static function (array $entry): bool {
        $query = $entry['query'];

        if (! str_contains($query, 'select')) {
            return false;
        }

        return str_contains($query, ' from "releases"')
            || str_contains($query, ' from `releases`')
            || str_contains($query, ' from [releases]')
            || str_contains($query, ' from releases ');
    })->values();

    $revisionTreeHydrationReads = $queries->filter(static function (array $entry): bool {
        $query = $entry['query'];

        if (! str_contains($query, 'photon_profile_revisions')) {
            return false;
        }

        if (str_contains($query, ' head_tree')) {
            return true;
        }

        return preg_match(
            '/select .*?(?:(?:[a-z0-9_"`\\[\\]]+)\\.tree(?:\\s+as|\\s*,|\\s+from)|(?:^|\\s|,)tree(?:\\s+as|\\s*,|\\s+from))/',
            $query,
        ) === 1;
    })->values();

    $importedEventPayloadReads = $queries->filter(static function (array $entry): bool {
        $query = $entry['query'];

        if (! str_contains($query, 'photon_events')) {
            return false;
        }

        return preg_match(
            '/select .*?(?:(?:[a-z0-9_"`\\[\\]]+)\\.payload(?:\\s+as|\\s*,|\\s+from)|(?:^|\\s|,)payload(?:\\s+as|\\s*,|\\s+from))/',
            $query,
        ) === 1;
    })->values();

    expect($releaseReads->count())->toBe(0)
        ->and($revisionTreeHydrationReads->all())->toBe([])
        ->and($importedEventPayloadReads->all())->toBe([]);
});

it('reimports a legacy branch when its tree changes and the source row has no tree_hash fingerprint', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-branch-tree-hash-fallback',
        'name' => 'Aurora Branch Tree Hash Fallback',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Fallback']]],
    ], [
        'tree_hash' => '',
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);

    expect(runProfileImportLegacy([
        '--branches' => true,
        '--json' => true,
    ])['code'])->toBe(0);

    DB::table('photon_profile_revisions')->where('id', $mainRevisionId)->update([
        'tree' => json_encode([
            'pages' => ['home' => ['document' => ['name' => 'Fallback Updated']]],
        ], JSON_THROW_ON_ERROR),
        'updated_at' => '2026-05-10 10:05:00',
    ]);

    $rerun = runProfileImportLegacy([
        '--branches' => true,
        '--json' => true,
    ]);

    expect($rerun['code'])->toBe(0);

    $payload = decodeProfileImportOutput($rerun['output']);
    $latestImportedPayload = json_decode((string) DB::table(EventStore::TABLE)
        ->where('aggregate_type', ProfileAggregate::TYPE)
        ->where('aggregate_id', $profileId)
        ->where('event_type', ProfileBranchImported::class)
        ->orderByDesc('append_order')
        ->value('payload'), true, 512, JSON_THROW_ON_ERROR);

    expectProfileImportStage($payload, 'branches', [
        'imported' => 1,
        'skipped' => 0,
        'failed' => 0,
        'processed' => 1,
    ], command: 'profile:import-legacy:branches');
    expect($latestImportedPayload['tree']['pages']['home']['document']['name'] ?? null)->toBe('Fallback Updated')
        ->and(DB::table(EventStore::TABLE)
            ->where('aggregate_type', ProfileAggregate::TYPE)
            ->where('aggregate_id', $profileId)
            ->where('event_type', ProfileBranchImported::class)
            ->count())->toBe(2);
});

it('reimports a mutated legacy branch during audit-and-swap so cutover reflects the latest head revision and policy', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-mutable-branch-cutover',
        'name' => 'Aurora Mutable Branch',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => [
            'home' => [
                'document' => ['name' => 'Original Home'],
            ],
        ],
    ], [
        'message' => 'Original snapshot',
        'created_at' => '2026-05-10 10:00:00',
    ]);
    $branchId = seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
        'created_at' => '2026-05-10 11:00:00',
        'updated_at' => '2026-05-10 11:00:00',
    ]);

    $restoreKernel = interceptConsoleCommandAround('photon:replay', function (
        Kernel $inner,
        string $command,
        array $parameters,
        $outputBuffer,
    ) use ($branchId, $mainRevisionId, $profileId): int {
        $exitCode = $inner->call($command, $parameters, $outputBuffer);

        $updatedRevisionId = seedMigrationRevision($profileId, [
            'pages' => [
                'home' => [
                    'document' => ['name' => 'Updated Home'],
                ],
            ],
        ], [
            'branch_name' => 'main',
            'parents' => [$mainRevisionId],
            'message' => 'Updated snapshot',
            'created_at' => '2026-05-10 12:00:00',
            'updated_at' => '2026-05-10 12:00:00',
        ]);

        DB::table('photon_profiles')->where('id', $profileId)->update([
            'name' => 'Aurora Mutable Branch Updated',
            'updated_at' => '2026-05-10 12:01:00',
        ]);
        DB::table('photon_profile_branches')->where('id', $branchId)->update([
            'head_revision_id' => $updatedRevisionId,
            'direct_write_policy' => 'forbidden',
            'updated_at' => '2026-05-10 12:02:00',
        ]);

        return $exitCode;
    });

    try {
        $result = runProfileImportLegacy([
            '--audit-and-swap' => true,
            '--json' => true,
        ]);
    } finally {
        $restoreKernel();
    }

    expect($result['code'])->toBe(0);

    $payload = decodeProfileImportOutput($result['output']);
    $branchRuns = $payload['stages']['branches']['runs'] ?? [];
    $mutatedBranchRun = collect($branchRuns)
        ->skip(1)
        ->first(static fn (array $run): bool => ($run['counts']['imported'] ?? null) === 1
            && ($run['counts']['processed'] ?? null) === 1);

    expect($payload['status'] ?? null)->toBe('completed')
        ->and($payload['liveTarget'] ?? null)->toBe(ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET)
        ->and($payload['stages']['branches']['command'] ?? null)->toBe('profile:import-legacy:branches')
        ->and($payload['stages']['branches']['counts']['imported'] ?? null)->toBe(2)
        ->and(count($branchRuns))->toBeGreaterThanOrEqual(2)
        ->and($mutatedBranchRun)->not()->toBeNull();

    $manager = app(WebsiteProfileManager::class);
    $bridge = app(PhotonWorkspaceVersioningBridge::class);
    $workspace = new WebsiteProfileWorkspace($profileId, 'main');
    $photonWorkspace = new PhotonWorkspace(profileId: $profileId, branch: 'main');
    $bridge->forget($photonWorkspace);

    $managerPayload = comparableWorkspacePayload($manager->workspaceDashboard($workspace));
    $bridgePayload = comparableWorkspacePayload($bridge->describe($photonWorkspace));

    expect($managerPayload['profile']['name'] ?? null)->toBe('Aurora Mutable Branch Updated')
        ->and($bridgePayload['profile']['name'] ?? null)->toBe('Aurora Mutable Branch Updated')
        ->and($managerPayload['branch']['headRevisionId'] ?? null)->toBe($managerPayload['revision']['id'] ?? null)
        ->and($bridgePayload['branch']['headRevisionId'] ?? null)->toBe($bridgePayload['revision']['id'] ?? null)
        ->and($managerPayload['branch']['directWritePolicy'] ?? null)->toBe('forbidden')
        ->and($bridgePayload['branch']['directWritePolicy'] ?? null)->toBe('forbidden');

    expect(DB::table(EventStore::TABLE)
        ->where('event_type', ProfileBranchImported::class)
        ->where('aggregate_id', $profileId)
        ->count())->toBe(2);
});

it('backs legacy resume predicates with tuple indexes on every profile import source table', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('PostgreSQL planner assertions only apply to the pgsql test stack.');
    }

    $profileId = seedMigrationProfile([
        'key' => 'aurora-resume-indexes',
        'name' => 'Aurora Resume Indexes',
    ]);

    $mainRevisionId = null;

    foreach (range(0, 79) as $index) {
        $createdAt = (new DateTimeImmutable('2026-05-10 10:00:00+00:00'))
            ->modify(sprintf('+%d minutes', $index))
            ->format('Y-m-d H:i:s');
        $branchName = $index === 0 ? 'main' : 'branch-'.$index;

        $revisionId = seedMigrationRevision($profileId, [
            'pages' => ['home' => ['document' => ['name' => 'Revision '.$index]]],
        ], [
            'branch_name' => $branchName,
            'created_at' => $createdAt,
        ]);

        if ($mainRevisionId === null) {
            $mainRevisionId = $revisionId;
        }

        seedMigrationBranch($profileId, $branchName, $revisionId, [
            'is_main' => $index === 0,
            'created_from_revision_id' => $mainRevisionId,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
            'direct_write_policy' => $index === 0 ? 'allowed' : ($index % 2 === 0 ? 'forbidden' : 'allowed'),
        ]);

        seedMigrationAudit($profileId, 'profile.resume.indexed', [
            'created_at' => $createdAt,
            'payload' => ['index' => $index],
        ]);
    }

    DB::statement('ANALYZE photon_profile_revisions');
    DB::statement('ANALYZE photon_profile_branches');
    DB::statement('ANALYZE photon_profile_audits');

    $revisionPlan = explainQueryPlan(
        'SELECT id FROM photon_profile_revisions WHERE (created_at, id) > (?, ?) ORDER BY created_at, id LIMIT 5',
        ['2026-05-10 10:50:00', '00000000-0000-0000-0000-000000000000'],
    );
    $branchPlan = explainQueryPlan(
        'SELECT id FROM photon_profile_branches WHERE (updated_at, id) > (?, ?) ORDER BY updated_at, id LIMIT 5',
        ['2026-05-10 10:50:00', '00000000-0000-0000-0000-000000000000'],
    );
    $auditPlan = explainQueryPlan(
        'SELECT id FROM photon_profile_audits WHERE (created_at, id) > (?, ?) ORDER BY created_at, id LIMIT 5',
        ['2026-05-10 10:50:00', '00000000-0000-0000-0000-000000000000'],
    );

    expect($revisionPlan)->toContain('photon_profile_revisions_created_id_idx');
    expect($branchPlan)->toContain('photon_profile_branches_updated_id_idx');
    expect($auditPlan)->toContain('photon_profile_audits_created_id_idx');
});

it('backs latest imported branch lookups with the legacyBranchId event index', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('PostgreSQL planner assertions only apply to the pgsql test stack.');
    }

    $profileId = seedMigrationProfile([
        'key' => 'aurora-branch-latest-index',
        'name' => 'Aurora Branch Latest Index',
    ]);
    $legacyBranchIds = [];
    $mainRevisionId = null;

    foreach (range(0, 89) as $index) {
        $createdAt = (new DateTimeImmutable('2026-05-10 10:00:00+00:00'))
            ->modify(sprintf('+%d minutes', $index))
            ->format('Y-m-d H:i:s');
        $branchName = $index === 0 ? 'main' : 'branch-'.$index;

        $revisionId = seedMigrationRevision($profileId, [
            'pages' => ['home' => ['document' => ['name' => 'Branch '.$index]]],
        ], [
            'branch_name' => $branchName,
            'created_at' => $createdAt,
        ]);

        if ($mainRevisionId === null) {
            $mainRevisionId = $revisionId;
        }

        $legacyBranchIds[] = seedMigrationBranch($profileId, $branchName, $revisionId, [
            'is_main' => $index === 0,
            'created_from_revision_id' => $mainRevisionId,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
            'direct_write_policy' => $index % 2 === 0 ? 'forbidden' : 'allowed',
        ]);
    }

    $result = runJsonArtisanCommand('profile:import-legacy:branches', [
        '--json' => true,
    ]);

    expect($result['code'])->toBe(0);

    DB::statement('ANALYZE photon_events');
    $sql = implode(' UNION ALL ', array_fill(0, 3, <<<SQL
        (
            SELECT ? AS legacy_branch_id, payload
            FROM photon_events
            WHERE aggregate_type = ?
              AND event_type = ?
              AND jsonb_extract_path_text(payload, 'legacyBranchId') = ?
            ORDER BY append_order DESC
            LIMIT 1
        )
        SQL));
    $plan = explainAnalyzeQueryPlan(
        $sql,
        [
            $legacyBranchIds[12],
            ProfileAggregate::TYPE,
            ProfileBranchImported::class,
            $legacyBranchIds[12],
            $legacyBranchIds[27],
            ProfileAggregate::TYPE,
            ProfileBranchImported::class,
            $legacyBranchIds[27],
            $legacyBranchIds[51],
            ProfileAggregate::TYPE,
            ProfileBranchImported::class,
            $legacyBranchIds[51],
        ],
    );

    expect($plan)->toContain('profile_imported_branch_latest_idx')
        ->and($plan)->not->toContain('Rows Removed by Filter');
});

it('keeps legacy-only profile rows out of runtime workspace payloads before import', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-runtime-no-fallback',
        'name' => 'Aurora Runtime No Fallback',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => [
            'home' => [
                'document' => ['name' => 'Legacy Only Home'],
            ],
        ],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);

    $manager = app(WebsiteProfileManager::class);
    $dashboard = $manager->workspaceDashboard();

    expect($manager->activeWorkspace($profileId))->toBeNull()
        ->and($dashboard['activeWorkspace'] ?? null)->toBeNull()
        ->and(collect($dashboard['profiles'] ?? [])->pluck('id')->all())->not->toContain($profileId)
        ->and(fn () => $manager->workspaceDashboard(new WebsiteProfileWorkspace($profileId, 'main')))
        ->toThrow(ProfileWorkspaceNotFoundException::class);
});

it('keeps manager and bridge payloads equivalent across audit import swap while preserving the all-rail stage contract', function (): void {
    $profileId = seedMigrationProfile();
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => [
            'home' => [
                'document' => ['name' => 'Home'],
            ],
        ],
        'site' => ['settings' => ['locale' => 'en']],
    ], [
        'message' => 'Initial snapshot',
        'created_at' => '2026-05-10 10:00:00',
    ]);
    $experimentRevisionId = seedMigrationRevision($profileId, [
        'pages' => [
            'home' => [
                'document' => ['name' => 'Experiment Home'],
            ],
        ],
        'site' => ['settings' => ['locale' => 'en']],
    ], [
        'branch_name' => 'experiment',
        'parents' => [$mainRevisionId],
        'message' => 'Experiment snapshot',
        'created_at' => '2026-05-10 10:10:00',
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
        'created_at' => '2026-05-10 11:00:00',
    ]);
    seedMigrationBranch($profileId, 'experiment', $experimentRevisionId, [
        'created_from_revision_id' => $mainRevisionId,
        'created_at' => '2026-05-10 11:05:00',
        'updated_at' => '2026-05-10 11:10:00',
    ]);
    $auditId = seedMigrationAudit($profileId, 'profile.branch.created', [
        'payload' => ['branch' => 'experiment'],
    ]);

    $manager = app(WebsiteProfileManager::class);
    $bridge = app(PhotonWorkspaceVersioningBridge::class);
    $profileWorkspace = new WebsiteProfileWorkspace($profileId, 'main');
    $photonWorkspace = new PhotonWorkspace(profileId: $profileId, branch: 'main');

    expect(fn () => $manager->workspaceDashboard($profileWorkspace))
        ->toThrow(ProfileWorkspaceNotFoundException::class);

    $result = runProfileImportLegacy([
        '--audit-and-swap' => true,
        '--json' => true,
    ]);

    expect($result['code'])->toBe(0);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('completed')
        ->and($payload['liveTarget'] ?? null)->toBe(ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET)
        ->and($payload['stages']['revisions']['operationId'] ?? null)->toBeString()
        ->and($payload['stages']['branches']['command'] ?? null)->toBe('profile:import-legacy:branches')
        ->and($payload['stages']['branches']['operationId'] ?? null)->toBeString()
        ->and($payload['stages']['audits']['operationId'] ?? null)->toBeString()
        ->and($payload['replay']['status'] ?? null)->toBe('completed')
        ->and($payload['replay']['operationId'] ?? null)->toBeString()
        ->and($payload['catchUp']['status'] ?? null)->toBe('completed')
        ->and($payload['catchUp']['operationId'] ?? null)->toBeString()
        ->and($payload['swap']['status'] ?? null)->toBe('completed')
        ->and($payload['swap']['swapOperationId'] ?? null)->toBeString()
        ->and($payload['stages']['revisions']['runs'] ?? [])->toHaveCount(2)
        ->and($payload['stages']['branches']['runs'] ?? [])->toHaveCount(2)
        ->and($payload['stages']['audits']['runs'] ?? [])->toHaveCount(2);
    expectProfileImportStage($payload, 'revisions', [
        'imported' => 2,
        'skipped' => 0,
        'failed' => 0,
        'processed' => 2,
    ], command: 'profile:import-legacy:revisions');
    expectProfileImportStage($payload, 'branches', [
        'imported' => 2,
        'skipped' => 0,
        'failed' => 0,
        'processed' => 2,
    ], command: 'profile:import-legacy:branches');
    expectProfileImportStage($payload, 'audits', [
        'imported' => 1,
        'skipped' => 0,
        'failed' => 0,
        'processed' => 1,
    ], command: 'profile:import-legacy:audits');

    expect($payload['stages']['revisions']['runs'][1]['progressDetail']['resumeFrom'] ?? null)
        ->toBe($payload['stages']['revisions']['runs'][0]['progressDetail']['watermark'] ?? null)
        ->and($payload['stages']['revisions']['runs'][1]['counts']['processed'] ?? null)->toBe(0)
        ->and($payload['stages']['branches']['runs'][1]['progressDetail']['resumeFrom'] ?? null)
        ->toBe($payload['stages']['branches']['runs'][0]['progressDetail']['watermark'] ?? null)
        ->and($payload['stages']['branches']['runs'][1]['counts']['processed'] ?? null)->toBe(0)
        ->and($payload['stages']['audits']['runs'][1]['progressDetail']['resumeFrom'] ?? null)
        ->toBe($payload['stages']['audits']['runs'][0]['progressDetail']['watermark'] ?? null)
        ->and($payload['stages']['audits']['runs'][1]['counts']['processed'] ?? null)->toBe(0);

    $bridge->forget($photonWorkspace);

    DB::table('photon_profiles')->where('id', $profileId)->update([
        'name' => 'Legacy Drift After Swap',
        'updated_at' => '2026-05-10 13:00:00',
    ]);
    DB::table('photon_profile_revisions')->where('id', $mainRevisionId)->update([
        'tree_hash' => 'legacy-drift-after-swap',
        'tree' => json_encode([
            'pages' => [
                'home' => [
                    'document' => ['name' => 'Legacy Drifted Home'],
                ],
            ],
        ], JSON_THROW_ON_ERROR),
        'updated_at' => '2026-05-10 13:00:00',
    ]);

    $afterManager = comparableWorkspacePayload($manager->workspaceDashboard($profileWorkspace));
    $afterBridge = comparableWorkspacePayload($bridge->describe($photonWorkspace));

    expect($afterManager)->toBe($afterBridge)
        ->and($afterManager['profile']['id'] ?? null)->toBe($profileId)
        ->and($afterManager['profile']['name'] ?? null)->toBe('Aurora Migration')
        ->and($afterManager['snapshot']['pages']['home']['document']['name'] ?? null)->toBe('Home')
        ->and(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
            ->where('projection_type', ProfileProjectionRebuildDefinition::TYPE)
            ->value('live_target'))->toBe(ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET)
        ->and(DB::table(EventStore::TABLE)
            ->where('event_type', ProfileAuditImported::class)
            ->where('aggregate_id', $profileId)
            ->whereRaw('metadata::text like ?', ['%'.$auditId.'%'])
            ->count())->toBe(1);
});

it('refuses post-cutover profile imports before touching legacy source tables, including hidden stage commands', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-post-cutover-guard',
        'name' => 'Aurora Post Cutover Guard',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => [
            'home' => [
                'document' => ['name' => 'Home'],
            ],
        ],
    ], [
        'message' => 'Initial snapshot',
        'created_at' => '2026-05-10 10:00:00',
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
        'created_at' => '2026-05-10 11:00:00',
    ]);
    seedMigrationAudit($profileId, 'profile.branch.created', [
        'payload' => ['branch' => 'main'],
    ]);

    expect(runProfileImportLegacy([
        '--audit-and-swap' => true,
        '--json' => true,
    ])['code'])->toBe(0);

    DB::table('photon_profiles')->where('id', $profileId)->update([
        'name' => 'Legacy Drift',
        'updated_at' => '2026-05-10 13:00:00',
    ]);
    DB::table('photon_profile_revisions')->where('id', $mainRevisionId)->update([
        'tree_hash' => 'legacy-drift',
        'tree' => json_encode(['pages' => ['home' => ['document' => ['name' => 'Drifted']]]], JSON_THROW_ON_ERROR),
    ]);

    $lateRevisionId = seedMigrationRevision($profileId, [
        'pages' => [
            'home' => [
                'document' => ['name' => 'Late Branch'],
            ],
        ],
    ], [
        'branch_name' => 'late-branch',
        'created_at' => '2026-05-10 13:10:00',
    ]);
    seedMigrationBranch($profileId, 'late-branch', $lateRevisionId, [
        'created_from_revision_id' => $mainRevisionId,
        'created_at' => '2026-05-10 13:11:00',
        'updated_at' => '2026-05-10 13:11:00',
    ]);
    seedMigrationAudit($profileId, 'profile.branch.created', [
        'payload' => ['branch' => 'late-branch'],
        'created_at' => '2026-05-10 13:12:00',
    ]);

    $collectLegacySourceQueries = static function (): array {
        return collect(DB::getQueryLog())
            ->pluck('query')
            ->map(static fn (mixed $query): string => strtolower(trim(preg_replace('/\s+/', ' ', (string) $query) ?? (string) $query)))
            ->filter(static fn (string $query): bool => str_contains($query, 'photon_profile_revisions')
                || str_contains($query, 'photon_profile_branches')
                || str_contains($query, 'photon_profile_audits'))
            ->values()
            ->all();
    };

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $publicRerun = runProfileImportLegacy([
            '--audit-and-swap' => true,
            '--json' => true,
        ]);
    } finally {
        $publicQueries = $collectLegacySourceQueries();
    }

    expect($publicRerun['code'])->toBe(1);

    $publicPayload = decodeProfileImportOutput($publicRerun['output']);

    expect($publicPayload['status'] ?? null)->toBe('failed')
        ->and($publicPayload['error'] ?? '')->toContain('live target')
        ->and($publicPayload['error'] ?? '')->toContain(ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET)
        ->and(array_key_exists('liveTarget', $publicPayload))->toBeFalse()
        ->and($publicQueries)->toBe([]);

    foreach ([
        'profile:import-legacy:revisions',
        'profile:import-legacy:branches',
        'profile:import-legacy:audits',
    ] as $command) {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $result = runJsonArtisanCommand($command, [
                '--json' => true,
            ]);
        } finally {
            $queries = $collectLegacySourceQueries();
        }

        expect($result['code'])->toBe(1);

        $payload = decodeProfileImportOutput($result['output']);

        expect($payload['status'] ?? null)->toBe('failed')
            ->and($payload['error'] ?? '')->toContain('live target')
            ->and($payload['error'] ?? '')->toContain(ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET)
            ->and($queries)->toBe([]);
    }

    expect(DB::table(EventStore::TABLE)->where('event_type', ProfileAuditImported::class)->count())->toBe(1)
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileSnapshotImported::class)->count())->toBe(1)
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileBranchImported::class)->count())->toBe(1);
});

it('rejects branch import when legacy direct_write_policy is malformed even if a corrupted legacy row slips past storage guards', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-invalid-branch-policy',
        'name' => 'Aurora Invalid Branch Policy',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);

    if (DB::connection()->getDriverName() === 'pgsql') {
        DB::statement('ALTER TABLE photon_profile_branches DROP CONSTRAINT IF EXISTS photon_profile_branches_direct_write_policy_check');
    }

    $branchId = seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
        'direct_write_policy' => 'read_only',
    ]);

    $result = runProfileImportLegacy([
        '--branches' => true,
        '--json' => true,
    ]);

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? null)->toBeString()
        ->and($payload['error'] ?? '')->toContain($branchId)
        ->and($payload['error'] ?? '')->toContain('read_only')
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileBranchImported::class)->count())->toBe(0);
});

it('fails branch import before append when structured legacy JSON columns decode to scalars', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-branch-structured-json',
        'name' => 'Aurora Branch Structured Json',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);
    $branchId = seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);

    DB::table('photon_profiles')->where('id', $profileId)->update([
        'source' => json_encode('spoofed-source', JSON_THROW_ON_ERROR),
        'meta' => json_encode(1, JSON_THROW_ON_ERROR),
    ]);
    DB::table('photon_profile_revisions')->where('id', $mainRevisionId)->update([
        'tree' => json_encode('oops', JSON_THROW_ON_ERROR),
    ]);
    DB::table('photon_profile_branches')->where('id', $branchId)->update([
        'created_by' => json_encode('spoofed-actor', JSON_THROW_ON_ERROR),
        'meta' => json_encode(1, JSON_THROW_ON_ERROR),
    ]);

    $result = runProfileImportLegacy([
        '--branches' => true,
        '--json' => true,
    ]);

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);
    $error = (string) ($payload['error'] ?? '');

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($error)->toContain($branchId)
        ->and(collect(['profile_source', 'profile_meta', 'head_tree', 'created_by', 'meta'])
            ->contains(static fn (string $field): bool => str_contains($error, $field)))->toBeTrue()
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileBranchImported::class)->count())->toBe(0);
});

it('fails revision import before append when a structured legacy JSON column is invalid or null', function (string $field, Closure $mutate): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-revision-structured-json-'.$field,
        'name' => 'Aurora Revision Structured Json '.str_replace('_', ' ', $field),
    ]);
    $revisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);

    $mutate($profileId, $revisionId);

    $result = runProfileImportLegacy([
        '--revisions' => true,
        '--json' => true,
    ]);

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? '')->toContain($revisionId)
        ->and($payload['error'] ?? '')->toContain($field)
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileSnapshotImported::class)->count())->toBe(0);
})->with('invalid revision structured json fields');

it('fails audit import before append when a structured legacy JSON column is invalid or null', function (string $field, Closure $mutate): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-audit-structured-json-'.$field,
        'name' => 'Aurora Audit Structured Json '.str_replace('_', ' ', $field),
    ]);
    $auditId = seedMigrationAudit($profileId, 'profile.audit.logged');

    $mutate($auditId);

    $result = runProfileImportLegacy([
        '--audits' => true,
        '--json' => true,
    ]);

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? '')->toContain($auditId)
        ->and($payload['error'] ?? '')->toContain($field)
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileAuditImported::class)->count())->toBe(0);
})->with('invalid audit structured json fields');

it('aborts the revision stage after the first fatal structured JSON row instead of scanning a valid tail', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-revision-fatal-first-row',
        'name' => 'Aurora Revision Fatal First Row',
    ]);
    $badRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Bad Row']]],
    ], [
        'created_at' => '2026-05-10 10:00:00',
    ]);
    mutateLegacyRevisionStructuredJson('profile_source', null)($profileId, $badRevisionId);

    foreach (range(1, 300) as $index) {
        $timestamp = (new DateTimeImmutable('2026-05-10 11:00:00+00:00'))
            ->modify(sprintf('+%d minutes', $index))
            ->format('Y-m-d H:i:s');

        seedMigrationRevision($profileId, [
            'pages' => ['home' => ['document' => ['name' => 'Valid '.$index]]],
        ], [
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
            'message' => 'Valid '.$index,
            'branch_name' => 'branch-'.$index,
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $result = runJsonArtisanCommand('profile:import-legacy:revisions', [
            '--json' => true,
        ]);
    } finally {
        $queries = collect(DB::getQueryLog())
            ->map(static fn (array $entry): array => [
                'query' => strtolower(trim(preg_replace('/\s+/', ' ', (string) ($entry['query'] ?? '')) ?? (string) ($entry['query'] ?? ''))),
                'bindings' => $entry['bindings'] ?? [],
            ]);
    }

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['counts']['processed'] ?? null)->toBe(1)
        ->and($payload['counts']['failed'] ?? null)->toBe(1)
        ->and($payload['progressDetail']['watermark']['id'] ?? null)->toBe($badRevisionId)
        ->and(legacyImportDuplicateLookupQueries($queries))->toBe([])
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileSnapshotImported::class)->count())->toBe(0);
});

it('aborts the audit stage after the first fatal structured JSON row instead of scanning a valid tail', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-audit-fatal-first-row',
        'name' => 'Aurora Audit Fatal First Row',
    ]);
    $badAuditId = seedMigrationAudit($profileId, 'profile.audit.bad-row', [
        'created_at' => '2026-05-10 12:00:00',
    ]);
    mutateLegacyAuditStructuredJson('payload', null)($badAuditId);

    foreach (range(1, 300) as $index) {
        $timestamp = (new DateTimeImmutable('2026-05-10 13:00:00+00:00'))
            ->modify(sprintf('+%d minutes', $index))
            ->format('Y-m-d H:i:s');

        seedMigrationAudit($profileId, 'profile.audit.valid-tail', [
            'created_at' => $timestamp,
            'payload' => ['index' => $index],
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $result = runJsonArtisanCommand('profile:import-legacy:audits', [
            '--json' => true,
        ]);
    } finally {
        $queries = collect(DB::getQueryLog())
            ->map(static fn (array $entry): array => [
                'query' => strtolower(trim(preg_replace('/\s+/', ' ', (string) ($entry['query'] ?? '')) ?? (string) ($entry['query'] ?? ''))),
                'bindings' => $entry['bindings'] ?? [],
            ]);
    }

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['counts']['processed'] ?? null)->toBe(1)
        ->and($payload['counts']['failed'] ?? null)->toBe(1)
        ->and($payload['progressDetail']['watermark']['id'] ?? null)->toBe($badAuditId)
        ->and(legacyImportDuplicateLookupQueries($queries))->toBe([])
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileAuditImported::class)->count())->toBe(0);
});

it('revalidates duplicate revision rows before duplicate-prefiltering so nullable structured JSON stays fail-closed', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-revision-duplicate-null-json',
        'name' => 'Aurora Revision Duplicate Null Json',
    ]);
    $revisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);

    expect(runJsonArtisanCommand('profile:import-legacy:revisions', [
        '--json' => true,
    ])['code'])->toBe(0);

    mutateLegacyRevisionStructuredJson('profile_source', null)($profileId, $revisionId);

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $rerun = runJsonArtisanCommand('profile:import-legacy:revisions', [
            '--json' => true,
        ]);
    } finally {
        $queries = collect(DB::getQueryLog())
            ->map(static fn (array $entry): array => [
                'query' => strtolower(trim(preg_replace('/\s+/', ' ', (string) ($entry['query'] ?? '')) ?? (string) ($entry['query'] ?? ''))),
                'bindings' => $entry['bindings'] ?? [],
            ]);
    }

    expect($rerun['code'])->toBe(1);

    $payload = decodeProfileImportOutput($rerun['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? '')->toContain($revisionId)
        ->and($payload['error'] ?? '')->toContain('profile_source')
        ->and(legacyImportDuplicateLookupQueries($queries))->toBe([])
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileSnapshotImported::class)->count())->toBe(1);
});

it('revalidates duplicate audit rows before duplicate-prefiltering so nullable structured JSON stays fail-closed', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-audit-duplicate-null-json',
        'name' => 'Aurora Audit Duplicate Null Json',
    ]);
    $auditId = seedMigrationAudit($profileId, 'profile.audit.logged');

    expect(runJsonArtisanCommand('profile:import-legacy:audits', [
        '--json' => true,
    ])['code'])->toBe(0);

    mutateLegacyAuditStructuredJson('payload', null)($auditId);

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $rerun = runJsonArtisanCommand('profile:import-legacy:audits', [
            '--json' => true,
        ]);
    } finally {
        $queries = collect(DB::getQueryLog())
            ->map(static fn (array $entry): array => [
                'query' => strtolower(trim(preg_replace('/\s+/', ' ', (string) ($entry['query'] ?? '')) ?? (string) ($entry['query'] ?? ''))),
                'bindings' => $entry['bindings'] ?? [],
            ]);
    }

    expect($rerun['code'])->toBe(1);

    $payload = decodeProfileImportOutput($rerun['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? '')->toContain($auditId)
        ->and($payload['error'] ?? '')->toContain('payload')
        ->and(legacyImportDuplicateLookupQueries($queries))->toBe([])
        ->and(DB::table(EventStore::TABLE)->where('event_type', ProfileAuditImported::class)->count())->toBe(1);
});

it('returns a failed top-level JSON envelope when no import mode is selected', function (): void {
    $result = runProfileImportLegacy([
        '--json' => true,
    ]);

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? null)->toBeString()
        ->and($payload['error'] ?? '')->toContain('Pass at least one import mode');
});

it('refuses audit-and-swap when a legacy revision structured JSON column is malformed and keeps the live target on legacy', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-bad-revision-json',
        'name' => 'Aurora Bad Revision Json',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);

    DB::table('photon_profiles')->where('id', $profileId)->update([
        'source' => json_encode('spoofed-source', JSON_THROW_ON_ERROR),
    ]);

    $result = runProfileImportLegacy([
        '--audit-and-swap' => true,
        '--json' => true,
    ]);

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? '')->toContain($mainRevisionId)
        ->and($payload['error'] ?? '')->toContain('profile_source')
        ->and(array_key_exists('replay', $payload))->toBeFalse()
        ->and(array_key_exists('swap', $payload))->toBeFalse()
        ->and(array_key_exists('liveTarget', $payload))->toBeFalse();

    expect(DB::table(EventStore::TABLE)->where('event_type', ProfileSnapshotImported::class)->count())->toBe(0)
        ->and(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
            ->where('projection_type', ProfileProjectionRebuildDefinition::TYPE)
            ->value('live_target'))->toBeNull();
});

it('refuses audit-and-swap when a required legacy revision structured JSON column is null and keeps the live target on legacy', function (string $field, Closure $mutate): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-null-revision-json-'.$field,
        'name' => 'Aurora Null Revision Json '.str_replace('_', ' ', $field),
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);

    $mutate($profileId, $mainRevisionId);

    $result = runProfileImportLegacy([
        '--audit-and-swap' => true,
        '--json' => true,
    ]);

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? '')->toContain($mainRevisionId)
        ->and($payload['error'] ?? '')->toContain($field)
        ->and(array_key_exists('replay', $payload))->toBeFalse()
        ->and(array_key_exists('swap', $payload))->toBeFalse()
        ->and(array_key_exists('liveTarget', $payload))->toBeFalse();

    expect(DB::table(EventStore::TABLE)->where('event_type', ProfileSnapshotImported::class)->count())->toBe(0)
        ->and(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
            ->where('projection_type', ProfileProjectionRebuildDefinition::TYPE)
            ->value('live_target'))->toBeNull();
})->with('null revision structured json fields');

it('refuses audit-and-swap when a legacy audit row is malformed and keeps the live target on legacy', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-bad-audit',
        'name' => 'Aurora Bad Audit',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);
    seedMigrationAudit(null, 'profile.deleted', [
        'payload' => ['reason' => 'broken'],
    ]);

    $result = runProfileImportLegacy([
        '--audit-and-swap' => true,
        '--json' => true,
    ]);

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? null)->toBeString()
        ->and($payload['error'] ?? '')->toContain('profile_id is required')
        ->and(array_key_exists('swap', $payload))->toBeFalse()
        ->and(array_key_exists('liveTarget', $payload))->toBeFalse();

    expect(DB::table(EventStore::TABLE)->where('event_type', ProfileAuditImported::class)->count())->toBe(0)
        ->and(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
            ->where('projection_type', ProfileProjectionRebuildDefinition::TYPE)
            ->value('live_target'))->toBeNull();
});

it('refuses audit-and-swap when a legacy audit structured JSON column is malformed and keeps the live target on legacy', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-bad-audit-json',
        'name' => 'Aurora Bad Audit Json',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);
    $auditId = seedMigrationAudit($profileId, 'profile.branch.created', [
        'payload' => ['branch' => 'main'],
    ]);

    DB::table('photon_profile_audits')->where('id', $auditId)->update([
        'payload' => json_encode('spoofed-payload', JSON_THROW_ON_ERROR),
    ]);

    $result = runProfileImportLegacy([
        '--audit-and-swap' => true,
        '--json' => true,
    ]);

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? '')->toContain($auditId)
        ->and($payload['error'] ?? '')->toContain('payload')
        ->and(array_key_exists('replay', $payload))->toBeFalse()
        ->and(array_key_exists('swap', $payload))->toBeFalse()
        ->and(array_key_exists('liveTarget', $payload))->toBeFalse();

    expect(DB::table(EventStore::TABLE)->where('event_type', ProfileAuditImported::class)->count())->toBe(0)
        ->and(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
            ->where('projection_type', ProfileProjectionRebuildDefinition::TYPE)
            ->value('live_target'))->toBeNull();
});

it('refuses audit-and-swap when a required legacy audit structured JSON column is null and keeps the live target on legacy', function (string $field, Closure $mutate): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-null-audit-json-'.$field,
        'name' => 'Aurora Null Audit Json '.str_replace('_', ' ', $field),
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);
    $auditId = seedMigrationAudit($profileId, 'profile.branch.created', [
        'payload' => ['branch' => 'main'],
    ]);

    $mutate($auditId);

    $result = runProfileImportLegacy([
        '--audit-and-swap' => true,
        '--json' => true,
    ]);

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? '')->toContain($auditId)
        ->and($payload['error'] ?? '')->toContain($field)
        ->and(array_key_exists('replay', $payload))->toBeFalse()
        ->and(array_key_exists('swap', $payload))->toBeFalse()
        ->and(array_key_exists('liveTarget', $payload))->toBeFalse();

    expect(DB::table(EventStore::TABLE)->where('event_type', ProfileAuditImported::class)->count())->toBe(0)
        ->and(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
            ->where('projection_type', ProfileProjectionRebuildDefinition::TYPE)
            ->value('live_target'))->toBeNull();
})->with('null audit structured json fields');

it('refuses audit-and-swap when replay reports a foreign rebuild identity and does not catch up or swap', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-replay-foreign-rebuild',
        'name' => 'Aurora Replay Foreign Rebuild',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);

    $foreignOperationId = (string) Str::uuid7();
    app(OperationalGuards::class)->create(
        $foreignOperationId,
        'foreign_projection',
        ProfileProjectionRebuildDefinition::SOURCE_TARGET,
        ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET,
    );

    $restoreKernel = interceptConsoleCommand('photon:replay', 0, [
        'status' => 'completed',
        'operationId' => $foreignOperationId,
        'type' => ProfileProjectionRebuildDefinition::TYPE,
        'target' => ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET,
    ]);

    try {
        $result = runProfileImportLegacy([
            '--audit-and-swap' => true,
            '--json' => true,
        ]);
    } finally {
        $restoreKernel();
    }

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? '')->toContain('Replay command returned rebuild')
        ->and($payload['error'] ?? '')->toContain('foreign_projection')
        ->and(array_key_exists('replay', $payload))->toBeFalse()
        ->and(array_key_exists('catchUp', $payload))->toBeFalse()
        ->and(array_key_exists('swap', $payload))->toBeFalse()
        ->and(array_key_exists('liveTarget', $payload))->toBeFalse();

    expect(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
        ->where('projection_type', ProfileProjectionRebuildDefinition::TYPE)
        ->value('live_target'))->toBeNull();
});

it('refuses audit-and-swap when swap reports a malformed success envelope and does not claim cutover', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-swap-contract-gap',
        'name' => 'Aurora Swap Contract Gap',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);

    $restoreKernel = interceptConsoleCommand('photon:replay:swap', 0, [
        'status' => 'completed',
        'swapOperationId' => (string) Str::uuid7(),
        'liveTarget' => 'legacy',
    ]);

    try {
        $result = runProfileImportLegacy([
            '--audit-and-swap' => true,
            '--json' => true,
        ]);
    } finally {
        $restoreKernel();
    }

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? null)->toBeString()
        ->and($payload['error'] ?? '')->toContain('rebuildOperationId')
        ->and(array_key_exists('liveTarget', $payload))->toBeFalse();

    expect(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
        ->where('projection_type', ProfileProjectionRebuildDefinition::TYPE)
        ->value('live_target'))->toBeNull();
});

it('refuses audit-and-swap when catch-up reports success without an operationId and does not swap', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-catch-up-contract-gap',
        'name' => 'Aurora Catch Up Contract Gap',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);

    $restoreKernel = interceptConsoleCommand('photon:replay:catch-up', 0, [
        'status' => 'completed',
    ]);

    try {
        $result = runProfileImportLegacy([
            '--audit-and-swap' => true,
            '--json' => true,
        ]);
    } finally {
        $restoreKernel();
    }

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? null)->toBeString()
        ->and($payload['error'] ?? '')->toContain('photon:replay:catch-up')
        ->and($payload['error'] ?? '')->toContain('operationId')
        ->and(array_key_exists('swap', $payload))->toBeFalse()
        ->and(array_key_exists('liveTarget', $payload))->toBeFalse();

    expect(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
        ->where('projection_type', ProfileProjectionRebuildDefinition::TYPE)
        ->value('live_target'))->toBeNull();
});

it('refuses audit-and-swap when catch-up reports a foreign operationId and does not swap', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-catch-up-foreign-operation',
        'name' => 'Aurora Catch Up Foreign Operation',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);

    $restoreKernel = interceptConsoleCommand('photon:replay:catch-up', 0, [
        'status' => 'completed',
        'operationId' => (string) Str::uuid7(),
    ]);

    try {
        $result = runProfileImportLegacy([
            '--audit-and-swap' => true,
            '--json' => true,
        ]);
    } finally {
        $restoreKernel();
    }

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? null)->toBeString()
        ->and($payload['error'] ?? '')->toContain('photon:replay:catch-up')
        ->and($payload['error'] ?? '')->toContain('operationId')
        ->and(array_key_exists('catchUp', $payload))->toBeFalse()
        ->and(array_key_exists('swap', $payload))->toBeFalse()
        ->and(array_key_exists('liveTarget', $payload))->toBeFalse();

    expect(DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
        ->where('projection_type', ProfileProjectionRebuildDefinition::TYPE)
        ->value('live_target'))->toBeNull();
});

it('refuses audit-and-swap when catch-up reports a failed status with a zero exit code', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-catch-up-failed-status',
        'name' => 'Aurora Catch Up Failed Status',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);

    $restoreKernel = interceptConsoleCommand('photon:replay:catch-up', 0, [
        'status' => 'failed',
        'error' => 'Simulated catch-up failure.',
        'operationId' => 'ignored-operation-id',
    ]);

    try {
        $result = runProfileImportLegacy([
            '--audit-and-swap' => true,
            '--json' => true,
        ]);
    } finally {
        $restoreKernel();
    }

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? null)->toBe('Simulated catch-up failure.')
        ->and(array_key_exists('swap', $payload))->toBeFalse()
        ->and(array_key_exists('liveTarget', $payload))->toBeFalse();
});

it('refuses audit-and-swap when a hidden rail stage reports a failed status with a zero exit code', function (): void {
    $profileId = seedMigrationProfile([
        'key' => 'aurora-stage-failed-status',
        'name' => 'Aurora Stage Failed Status',
    ]);
    $mainRevisionId = seedMigrationRevision($profileId, [
        'pages' => ['home' => ['document' => ['name' => 'Home']]],
    ]);
    seedMigrationBranch($profileId, 'main', $mainRevisionId, [
        'is_main' => true,
    ]);

    $restoreKernel = interceptConsoleCommand('profile:import-legacy:audits', 0, [
        'status' => 'failed',
        'operationId' => (string) Str::uuid7(),
        'counts' => [
            'imported' => 0,
            'skipped' => 0,
            'failed' => 1,
            'processed' => 1,
        ],
        'progressDetail' => [
            'source' => [
                'legacySource' => 'profile_audits',
            ],
            'failureSamples' => [
                [
                    'summary' => 'Simulated stage failure.',
                ],
            ],
        ],
        'error' => 'Simulated stage failure.',
    ]);

    try {
        $result = runProfileImportLegacy([
            '--audit-and-swap' => true,
            '--json' => true,
        ]);
    } finally {
        $restoreKernel();
    }

    expect($result['code'])->toBe(1);

    $payload = decodeProfileImportOutput($result['output']);

    expect($payload['status'] ?? null)->toBe('failed')
        ->and($payload['error'] ?? null)->toBe('Simulated stage failure.')
        ->and(array_key_exists('replay', $payload))->toBeFalse()
        ->and(array_key_exists('swap', $payload))->toBeFalse()
        ->and(array_key_exists('liveTarget', $payload))->toBeFalse();
});
