<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Profile\Aggregates\Profile as ProfileAggregate;
use Init\Photon\Profile\Events\ProfileBranchImported;
use Init\Photon\Profiles\Data\WebsiteProfileWorkspace;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Init\Photon\VersionedState\EventStore;

it('keeps imported-main dashboard fallback batched on sqlite and returns the latest policy per profile', function (): void {
    $manager = app(WebsiteProfileManager::class);
    $profiles = [];
    $appendOrder = 1000;

    foreach ([
        ['name' => 'Alpha Legacy', 'latest_policy' => 'forbidden', 'active' => true],
        ['name' => 'Beta Legacy', 'latest_policy' => 'allowed', 'active' => false],
        ['name' => 'Gamma Legacy', 'latest_policy' => 'forbidden', 'active' => false],
    ] as $index => $definition) {
        $profileId = (string) Str::uuid7();
        $revisionId = (string) Str::uuid7();
        $profiles[] = [
            'id' => $profileId,
            'revision_id' => $revisionId,
            'latest_policy' => $definition['latest_policy'],
        ];

        seedBoundaryLegacyProfile(
            profileId: $profileId,
            name: $definition['name'],
            active: $definition['active'],
        );
        seedBoundaryLegacyRevision(
            profileId: $profileId,
            revisionId: $revisionId,
            title: $definition['name'].' Hero',
        );

        foreach (['allow', $definition['latest_policy'] === 'forbidden' ? 'deny' : 'allow'] as $offset => $policy) {
            insertBoundaryImportedMainBranchEvent(
                profileId: $profileId,
                revisionId: $revisionId,
                aggregateVersion: 10 + ($index * 10) + $offset,
                appendOrder: $appendOrder++,
                directWritePolicy: $policy,
                recordedAt: sprintf('2026-05-26 14:%02d:00.000000', ($index * 2) + $offset),
            );
        }
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $dashboard = $manager->workspaceDashboard(new WebsiteProfileWorkspace($profiles[0]['id'], 'main'));
    $queries = DB::getQueryLog();

    DB::disableQueryLog();

    $profilesById = collect($dashboard['profiles'])->keyBy('id');
    $importedMainQueries = sqliteImportedMainPolicyQueries($queries);

    expect(DB::connection()->getDriverName())->toBe('sqlite')
        ->and($dashboard['branch']['directWritePolicy'] ?? null)->toBe('forbidden')
        ->and($profilesById[(string) $profiles[0]['id']]['branchPolicies']['mainDirectWritePolicy'] ?? null)->toBe('forbidden')
        ->and($profilesById[(string) $profiles[1]['id']]['branchPolicies']['mainDirectWritePolicy'] ?? null)->toBe('allowed')
        ->and($profilesById[(string) $profiles[2]['id']]['branchPolicies']['mainDirectWritePolicy'] ?? null)->toBe('forbidden')
        ->and($importedMainQueries)->toHaveCount(1)
        ->and($importedMainQueries[0]['query'])->toContain('max(append_order)')
        ->and($importedMainQueries[0]['query'])->toContain('join')
        ->and($importedMainQueries[0]['query'])->toContain('latest_imported_main_branches')
        ->and($importedMainQueries[0]['query'])->not->toContain('distinct on')
        ->and($importedMainQueries[0]['bindings'])->toContain(ProfileAggregate::TYPE, ProfileBranchImported::class, 'main')
        ->and($importedMainQueries[0]['bindings'])->toContain($profiles[0]['id'], $profiles[1]['id'], $profiles[2]['id']);
});

function seedBoundaryLegacyProfile(string $profileId, string $name, bool $active): void
{
    DB::table('photon_profiles')->insert([
        'id' => $profileId,
        'key' => Str::slug($name),
        'name' => $name,
        'status' => $active ? 'active' : 'draft',
        'active_branch' => 'main',
        'main_branch_locked' => false,
        'source' => json_encode(['type' => 'blank'], JSON_THROW_ON_ERROR),
        'meta' => json_encode([], JSON_THROW_ON_ERROR),
        'created_at' => '2026-05-26 13:00:00.000000',
        'updated_at' => '2026-05-26 13:00:00.000000',
    ]);
}

function seedBoundaryLegacyRevision(string $profileId, string $revisionId, string $title): void
{
    DB::table('photon_profile_revisions')->insert([
        'id' => $revisionId,
        'profile_id' => $profileId,
        'branch_name' => 'main',
        'parents' => json_encode([], JSON_THROW_ON_ERROR),
        'message' => 'Legacy snapshot',
        'actor' => json_encode(['id' => 'legacy-import', 'type' => 'system', 'label' => 'Legacy Import'], JSON_THROW_ON_ERROR),
        'change_summary' => json_encode(['seeded' => true], JSON_THROW_ON_ERROR),
        'tree_hash' => Str::uuid7()->toString(),
        'tree' => json_encode([
            'pages' => [
                'page:home' => [
                    'document' => [
                        'locales' => [
                            'en' => [
                                'id' => 'home',
                                'name' => 'Home',
                                'route' => '/',
                                'updatedAt' => '2026-05-26T13:00:00.000Z',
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
        ], JSON_THROW_ON_ERROR),
        'created_at' => '2026-05-26 13:05:00.000000',
        'updated_at' => '2026-05-26 13:05:00.000000',
    ]);
}

function insertBoundaryImportedMainBranchEvent(
    string $profileId,
    string $revisionId,
    int $aggregateVersion,
    int $appendOrder,
    string $directWritePolicy,
    string $recordedAt,
): void {
    DB::table(EventStore::TABLE)->insert([
        'event_id' => (string) Str::uuid7(),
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
                'key' => 'legacy-boundary',
                'name' => 'Legacy Boundary',
                'status' => 'draft',
                'active_branch' => 'main',
                'main_branch_locked' => false,
                'source' => ['type' => 'blank'],
                'meta' => [],
            ],
            'branchName' => 'main',
            'branchState' => ProfileBranchImported::STATE_DRAFT,
            'headRevisionId' => $revisionId,
            'createdFromRevisionId' => $revisionId,
            'isMain' => true,
            'isLocked' => false,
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
 * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
 * @return list<array{query: string, bindings: array<int, mixed>}>
 */
function sqliteImportedMainPolicyQueries(array $queries): array
{
    return collect($queries)
        ->filter(function (array $query): bool {
            if (! str_contains($query['query'], 'photon_events')) {
                return false;
            }

            if (! in_array(ProfileBranchImported::class, $query['bindings'], true)) {
                return false;
            }

            $sql = strtolower($query['query']);

            return str_contains($sql, 'max(append_order)')
                && str_contains($sql, 'join')
                && str_contains($sql, 'latest_imported_main_branches');
        })
        ->map(static fn (array $query): array => [
            'query' => strtolower($query['query']),
            'bindings' => $query['bindings'],
        ])
        ->values()
        ->all();
}
