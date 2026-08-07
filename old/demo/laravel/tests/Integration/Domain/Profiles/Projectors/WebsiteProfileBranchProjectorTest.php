<?php

declare(strict_types=1);

namespace Tests\Integration\Domain\Profiles\Projectors;

use App\Domain\Profiles\WebsiteProfile as DemoWebsiteProfile;
use App\Domain\Profiles\Events\WebsiteProfileWasBranched;
use App\Domain\Profiles\Projectors\WebsiteProfileBranchProjector;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Init\Photon\Profile\Aggregates\Profile as ProfileAggregate;
use Init\Photon\Profile\Events\ProfileWasBranched;
use Init\Photon\Profile\Views\ProfileRevisionView;
use Init\Photon\Profile\Views\ProfileView;
use Init\Photon\Profiles\Data\WebsiteProfileSource;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorDispatchContext;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\StoredEventEnvelope;
use Init\Photon\VersionedState\StoredEventHydrator;
use Init\Photon\VersionedState\Releases\Release;
use Tests\TestCase;

final class WebsiteProfileBranchProjectorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('photon.versioned_state.async.dispatch_drain_job', false);
    }

    public function test_it_registers_the_branch_event_and_projector_in_the_demo_app(): void
    {
        $this->assertTrue(app(EventTypeRegistry::class)->isRegistered(WebsiteProfileWasBranched::class));
        $this->assertTrue(app(EventTypeRegistry::class)->isRegistered(ProfileWasBranched::class));
        $this->assertSame(
            ProfileWasBranched::class,
            app(EventTypeRegistry::class)->classFor(WebsiteProfileWasBranched::class),
        );
        $this->assertTrue(
            collect(app(ProjectorRegistry::class)->all())
                ->contains(static fn (object $projector): bool => $projector instanceof WebsiteProfileBranchProjector),
        );
    }

    public function test_it_materializes_a_branch_row_via_the_event_store_append_path_with_the_expected_query_budget(): void
    {
        ['profileId' => $profileId, 'revisionId' => $mainRevisionId] = $this->createProjectedProfile(actorId: 'owner-1');

        ['queries' => $queries] = $this->captureLoggedQueries(
            static function () use ($profileId, $mainRevisionId): void {
                app(EventStore::class)->append(
                    new WebsiteProfileWasBranched('draft', $mainRevisionId, ['id' => 'tester']),
                    ProfileAggregate::TYPE,
                    $profileId,
                    1,
                    new AppendContext(
                        recordedAt: new DateTimeImmutable('2026-06-03 12:00:00', new DateTimeZone('UTC')),
                    ),
                );
            },
        );

        $this->assertDatabaseCount('photon_profile_branches', 2);
        $this->assertDatabaseHas('photon_profile_branches', [
            'profile_id' => $profileId,
            'name' => 'draft',
            'head_revision_id' => $mainRevisionId,
            'created_from_revision_id' => $mainRevisionId,
            'is_main' => false,
            'is_locked' => false,
            'direct_write_policy' => 'allowed',
        ]);

        $createdBy = DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'draft')
            ->value('created_by');

        $this->assertSame(12, $this->countQueriesForAppendPathBudget($queries), $this->appendPathBudgetDebugMessage($queries));
        $this->assertSame(1, count($this->profileBranchTableQueries($queries)));
        $this->assertSame(1, count($this->queriesTouchingTable($queries, 'photon_profile_revision_views')));
        $this->assertSame(1, count($this->queriesTouchingTable($queries, 'photon_projector_processed_events')));
        $this->assertSame(1, count($this->queriesContaining($queries, 'pg_advisory_xact_lock')));
        $this->assertSame(2, count($this->queriesTouchingTable($queries, 'photon_event_write_guards')));
        $this->assertSame(1, count($this->queriesTouchingTable($queries, 'photon_events')));
        $this->assertSame(1, count($this->queriesTouchingTable($queries, 'photon_event_partitions')));
        $this->assertSame(1, count($this->queriesContaining($queries, 'nextval(')));
        $this->assertSame(3, count($this->queriesTouchingTable($queries, 'event_outbox')));
        $this->assertIsString($createdBy);
        $this->assertSame(['id' => 'tester'], json_decode($createdBy, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame(
            ProfileWasBranched::class,
            DB::table('photon_events')
                ->where('aggregate_type', ProfileAggregate::TYPE)
                ->where('aggregate_id', $profileId)
                ->where('aggregate_version', 2)
                ->value('event_type'),
        );
    }

    public function test_it_keeps_the_registered_profile_aggregate_reconstitutable_after_branch_appends(): void
    {
        ['profileId' => $profileId, 'revisionId' => $mainRevisionId] = $this->createProjectedProfile(actorId: 'owner-replay');
        $recordedAt = new DateTimeImmutable('2026-06-03 12:05:00', new DateTimeZone('UTC'));

        app(EventStore::class)->append(
            new WebsiteProfileWasBranched('draft', $mainRevisionId, ['id' => 'tester']),
            ProfileAggregate::TYPE,
            $profileId,
            1,
            new AppendContext(
                recordedAt: $recordedAt,
            ),
        );

        /** @var class-string<ProfileAggregate>|null $aggregateClass */
        $aggregateClass = app(AggregateRegistry::class)->classFor(ProfileAggregate::TYPE);
        $storedEvents = DB::table('photon_events')
            ->where('aggregate_type', ProfileAggregate::TYPE)
            ->where('aggregate_id', $profileId)
            ->whereNull('release_id')
            ->orderBy('append_order')
            ->get()
            ->all();

        $this->assertSame(ProfileAggregate::class, $aggregateClass);
        $this->assertCount(2, $storedEvents);
        $stream = array_map(
            static fn (object $row) => app(StoredEventHydrator::class)->hydrate(
                StoredEventEnvelope::fromDatabaseRow($row),
            ),
            $storedEvents,
        );

        /** @var ProfileAggregate $aggregate */
        $aggregate = $aggregateClass::reconstitute($stream);
        $this->assertTrue($aggregate->exists());
        $this->assertInstanceOf(ProfileWasBranched::class, $stream[1]);
        $this->assertSame(['main', 'draft'], $aggregate->branchNames());
        $this->assertSame($mainRevisionId, $aggregate->latestRevisionId());
        $this->assertSame(2, $aggregate->version());
    }

    public function test_it_hydrates_legacy_demo_branch_event_types_as_core_branch_events_for_replay(): void
    {
        $hydrated = app(StoredEventHydrator::class)->hydrate(
            new StoredEventEnvelope(
                eventId: '018fd1d7-55a0-7000-8000-000000000001',
                appendOrder: 1,
                aggregateType: ProfileAggregate::TYPE,
                aggregateId: '123e4567-e89b-12d3-a456-426614174000',
                aggregateVersion: 2,
                eventType: WebsiteProfileWasBranched::class,
                schemaVersion: 1,
                payload: [
                    'branchName' => 'draft',
                    'sourceRevisionId' => '123e4567-e89b-12d3-a456-426614174111',
                    'actor' => ['id' => 'tester'],
                ],
                metadata: [],
                parentEventId: null,
                releaseId: null,
                operationId: null,
                correlationId: null,
                effectiveAt: new DateTimeImmutable('2026-06-03 12:07:00', new DateTimeZone('UTC')),
                recordedAt: new DateTimeImmutable('2026-06-03 12:07:00', new DateTimeZone('UTC')),
                bumpsAggregateVersion: true,
            ),
        );

        $this->assertInstanceOf(ProfileWasBranched::class, $hydrated);
        $this->assertSame('draft', $hydrated->branchName());
        $this->assertSame('123e4567-e89b-12d3-a456-426614174111', $hydrated->sourceRevisionId());
    }

    public function test_it_keeps_the_demo_aggregate_reconstitutable_from_hydrated_branch_events(): void
    {
        $legacyHydrated = app(StoredEventHydrator::class)->hydrate(
            new StoredEventEnvelope(
                eventId: '018fd1d7-55a0-7000-8000-000000000002',
                appendOrder: 2,
                aggregateType: ProfileAggregate::TYPE,
                aggregateId: '123e4567-e89b-12d3-a456-426614174000',
                aggregateVersion: 2,
                eventType: WebsiteProfileWasBranched::class,
                schemaVersion: 1,
                payload: [
                    'branchName' => 'draft',
                    'sourceRevisionId' => '123e4567-e89b-12d3-a456-426614174111',
                    'actor' => ['id' => 'tester'],
                ],
                metadata: [],
                parentEventId: null,
                releaseId: null,
                operationId: null,
                correlationId: null,
                effectiveAt: new DateTimeImmutable('2026-06-03 12:08:00', new DateTimeZone('UTC')),
                recordedAt: new DateTimeImmutable('2026-06-03 12:08:00', new DateTimeZone('UTC')),
                bumpsAggregateVersion: true,
            ),
        );
        $coreHydrated = app(StoredEventHydrator::class)->hydrate(
            new StoredEventEnvelope(
                eventId: '018fd1d7-55a0-7000-8000-000000000003',
                appendOrder: 3,
                aggregateType: ProfileAggregate::TYPE,
                aggregateId: '123e4567-e89b-12d3-a456-426614174000',
                aggregateVersion: 3,
                eventType: ProfileWasBranched::class,
                schemaVersion: 1,
                payload: [
                    'branchName' => 'feature-b',
                    'sourceRevisionId' => '123e4567-e89b-12d3-a456-426614174222',
                    'actor' => ['id' => 'tester-2'],
                ],
                metadata: [],
                parentEventId: null,
                releaseId: null,
                operationId: null,
                correlationId: null,
                effectiveAt: new DateTimeImmutable('2026-06-03 12:09:00', new DateTimeZone('UTC')),
                recordedAt: new DateTimeImmutable('2026-06-03 12:09:00', new DateTimeZone('UTC')),
                bumpsAggregateVersion: true,
            ),
        );

        $aggregate = DemoWebsiteProfile::reconstitute([$legacyHydrated, $coreHydrated]);

        $this->assertSame(2, $aggregate->version());
        $this->assertSame(['draft', 'feature-b'], $aggregate->branchNames());
    }

    public function test_it_deduplicates_replayed_event_ids_during_replay_without_requerying_or_rewriting_branch_rows(): void
    {
        ['profileId' => $profileId, 'revisionId' => $mainRevisionId] = $this->createProjectedProfile(actorId: 'owner-2');
        $projector = app(WebsiteProfileBranchProjector::class);
        $event = new WebsiteProfileWasBranched('draft', $mainRevisionId, ['id' => 'tester']);

        ['queries' => $queries] = $this->captureLoggedQueries(
            static function () use ($projector, $event, $profileId): void {
                app(ReplayContext::class)->replaying(
                    static function () use ($projector, $event, $profileId): void {
                        app(ProjectorContext::class)->dispatching(
                            new ProjectorDispatchContext(
                                releaseId: null,
                                aggregateType: ProfileAggregate::TYPE,
                                aggregateId: $profileId,
                                aggregateVersion: 2,
                                recordedAt: new DateTimeImmutable('2026-06-03 12:10:00', new DateTimeZone('UTC')),
                            ),
                            static function () use ($projector, $event): void {
                                $projector->on($event);
                                $projector->on($event);
                            },
                        );
                    },
                );
            },
        );

        $this->assertDatabaseCount('photon_profile_branches', 2);
        $this->assertDatabaseHas('photon_profile_branches', [
            'profile_id' => $profileId,
            'name' => 'draft',
            'head_revision_id' => $mainRevisionId,
            'created_from_revision_id' => $mainRevisionId,
        ]);
        $this->assertSame(4, $this->countQueriesForReplayProjectionBudget($queries));
        $this->assertSame(1, count($this->profileBranchTableQueries($queries)));
        $this->assertSame(1, count($this->queriesTouchingTable($queries, 'photon_profile_revision_views')));
        $this->assertSame(2, count($this->queriesTouchingTable($queries, 'photon_projector_processed_events')));
    }

    public function test_it_batches_unique_replay_events_under_one_outer_transaction(): void
    {
        $this->withUnwrappedDefaultConnection(function (): void {
            $this->assertSame(0, DB::connection()->transactionLevel());

            ['profileId' => $profileId, 'revisionId' => $mainRevisionId] = $this->createProjectedProfile(actorId: 'owner-replay-batch');
            try {
                $projector = app(WebsiteProfileBranchProjector::class);
                $startedTransactions = 0;

                DB::connection()->beforeStartingTransaction(static function () use (&$startedTransactions): void {
                    $startedTransactions++;
                });

                ['queries' => $queries] = $this->captureLoggedQueries(
                    static function () use ($projector, $profileId, $mainRevisionId): void {
                        $projector->replayingInTransaction(static function () use ($projector, $profileId, $mainRevisionId): void {
                            foreach ([
                                [
                                    'branch' => 'draft',
                                    'version' => 2,
                                    'recordedAt' => '2026-06-03 12:11:00',
                                    'actor' => ['id' => 'replay-1'],
                                ],
                                [
                                    'branch' => 'feature-b',
                                    'version' => 3,
                                    'recordedAt' => '2026-06-03 12:12:00',
                                    'actor' => ['id' => 'replay-2'],
                                ],
                            ] as $entry) {
                                app(ProjectorContext::class)->dispatching(
                                    new ProjectorDispatchContext(
                                        releaseId: null,
                                        aggregateType: ProfileAggregate::TYPE,
                                        aggregateId: $profileId,
                                        aggregateVersion: $entry['version'],
                                        recordedAt: new DateTimeImmutable($entry['recordedAt'], new DateTimeZone('UTC')),
                                    ),
                                    static function () use ($projector, $entry, $mainRevisionId): void {
                                        $projector->on(
                                            new WebsiteProfileWasBranched(
                                                $entry['branch'],
                                                $mainRevisionId,
                                                $entry['actor'],
                                            ),
                                        );
                                    },
                                );
                            }
                        });
                    },
                );

                $this->assertSame(1, $startedTransactions);
                $this->assertSame(6, $this->countQueriesForReplayProjectionBudget($queries));
                $this->assertSame(2, count($this->profileBranchTableQueries($queries)));
                $this->assertSame(2, count($this->queriesTouchingTable($queries, 'photon_profile_revision_views')));
                $this->assertSame(2, count($this->queriesTouchingTable($queries, 'photon_projector_processed_events')));
                $this->assertDatabaseHas('photon_profile_branches', [
                    'profile_id' => $profileId,
                    'name' => 'draft',
                    'head_revision_id' => $mainRevisionId,
                    'created_from_revision_id' => $mainRevisionId,
                ]);
                $this->assertDatabaseHas('photon_profile_branches', [
                    'profile_id' => $profileId,
                    'name' => 'feature-b',
                    'head_revision_id' => $mainRevisionId,
                    'created_from_revision_id' => $mainRevisionId,
                ]);
            } finally {
                $this->deleteProjectedProfileArtifacts($profileId);
            }
        });
    }

    public function test_it_requires_a_dispatch_context(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('WebsiteProfileBranchProjector requires a projector dispatch context.');

        app(WebsiteProfileBranchProjector::class)->on(
            new WebsiteProfileWasBranched(
                'draft',
                '123e4567-e89b-12d3-a456-426614174444',
                ['id' => 'tester'],
            ),
        );
    }

    public function test_it_rejects_non_canonical_aggregate_ids_on_direct_dispatch(): void
    {
        ['profileId' => $profileId, 'revisionId' => $mainRevisionId] = $this->createProjectedProfile(actorId: 'owner-3');
        $projector = app(WebsiteProfileBranchProjector::class);

        foreach ([
            'blank' => [
                'aggregateId' => '   ',
                'expectedMessage' => 'WebsiteProfileBranchProjector requires a non-empty aggregate id in the projector dispatch context.',
            ],
            'padded' => [
                'aggregateId' => ' '.$profileId,
                'expectedMessage' => 'WebsiteProfileBranchProjector requires an exact aggregate id without surrounding whitespace.',
            ],
            'uppercase' => [
                'aggregateId' => strtoupper($profileId),
                'expectedMessage' => 'WebsiteProfileBranchProjector requires a canonical lower-case UUID aggregate id in the projector dispatch context.',
            ],
        ] as $label => $case) {
            try {
                app(ProjectorContext::class)->dispatching(
                    new ProjectorDispatchContext(
                        releaseId: null,
                        aggregateType: ProfileAggregate::TYPE,
                        aggregateId: $case['aggregateId'],
                        aggregateVersion: 2,
                        recordedAt: new DateTimeImmutable('2026-06-03 12:15:00', new DateTimeZone('UTC')),
                    ),
                    static function () use ($projector, $mainRevisionId): void {
                        $projector->on(
                            new WebsiteProfileWasBranched(
                                'draft',
                                $mainRevisionId,
                                ['id' => 'tester'],
                            ),
                        );
                    },
                );

                $this->fail(sprintf('Expected aggregate id alias [%s] to be rejected.', $label));
            } catch (\LogicException $exception) {
                $this->assertSame($case['expectedMessage'], $exception->getMessage());
            }

            $this->assertMainBranchOnly($profileId, $mainRevisionId, [
                'id' => 'owner-3',
                'type' => 'tester',
                'label' => 'Projection Test',
            ]);
            $this->assertSame(
                1,
                DB::table('photon_events')
                    ->where('aggregate_type', ProfileAggregate::TYPE)
                    ->where('aggregate_id', $profileId)
                    ->count(),
            );
        }
    }

    public function test_it_rejects_foreign_aggregate_streams_and_rolls_back_projection_writes(): void
    {
        ['profileId' => $profileId, 'revisionId' => $mainRevisionId] = $this->createProjectedProfile(actorId: 'owner-4');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('WebsiteProfileBranchProjector only supports aggregate type "profile"; "release" was dispatched.');

        try {
            app(EventStore::class)->append(
                new WebsiteProfileWasBranched('draft', $mainRevisionId, ['id' => 'tester']),
                Release::TYPE,
                $profileId,
                0,
                new AppendContext(
                    recordedAt: new DateTimeImmutable('2026-06-03 12:20:00', new DateTimeZone('UTC')),
                ),
            );
        } finally {
            $this->assertMainBranchOnly($profileId, $mainRevisionId, [
                'id' => 'owner-4',
                'type' => 'tester',
                'label' => 'Projection Test',
            ]);
            $this->assertSame(
                0,
                DB::table('photon_events')
                    ->where('aggregate_type', Release::TYPE)
                    ->where('aggregate_id', $profileId)
                    ->count(),
            );
        }
    }

    public function test_it_requires_an_existing_projected_main_branch_even_when_profile_view_exists(): void
    {
        $profileId = '123e4567-e89b-12d3-a456-426614174888';
        $revisionId = '123e4567-e89b-12d3-a456-426614174999';
        $recordedAt = new DateTimeImmutable('2026-06-03 12:25:00', new DateTimeZone('UTC'));

        $this->seedProjectedProfileViewWithoutMainBranch($profileId, $revisionId, $recordedAt);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            sprintf(
                'WebsiteProfileBranchProjector requires an existing projected main branch before branching; profile "%s" was not found or has no main branch projection.',
                $profileId,
            ),
        );

        try {
            app(EventStore::class)->append(
                new WebsiteProfileWasBranched('draft', $revisionId, ['id' => 'tester']),
                ProfileAggregate::TYPE,
                $profileId,
                0,
                new AppendContext(recordedAt: $recordedAt),
            );
        } finally {
            $this->assertDatabaseCount('photon_profile_branches', 0);
            $this->assertSame(
                0,
                DB::table('photon_events')
                    ->where('aggregate_type', ProfileAggregate::TYPE)
                    ->where('aggregate_id', $profileId)
                    ->count(),
            );
        }
    }

    public function test_it_rejects_invalid_live_branch_payloads_without_mutating_the_existing_main_branch(): void
    {
        foreach ([
            'whitespace-only' => [
                'branchName' => '   ',
                'expectedMessage' => 'WebsiteProfileBranchProjector requires a non-empty branch name after normalization.',
            ],
            'unicode-whitespace-only' => [
                'branchName' => "\u{00A0}\u{1680}",
                'expectedMessage' => 'WebsiteProfileBranchProjector requires a non-empty branch name after normalization.',
            ],
            'unicode-whitespace-main' => [
                'branchName' => "\u{00A0}main\u{00A0}",
                'expectedMessage' => 'WebsiteProfileBranchProjector rejects reserved branch name "main".',
            ],
            'unicode-whitespace-main-mixed-case' => [
                'branchName' => "\u{1680}MaIn\u{1680}",
                'expectedMessage' => 'WebsiteProfileBranchProjector rejects reserved branch name "main".',
            ],
            'confusable-main' => [
                'branchName' => "m\u{0430}in",
                'expectedMessage' => 'WebsiteProfileBranchProjector only accepts safe ASCII branch names.',
            ],
            'zero-width-copy' => [
                'branchName' => "draft\u{200B}copy",
                'expectedMessage' => 'WebsiteProfileBranchProjector only accepts safe ASCII branch names.',
            ],
        ] as $label => $case) {
            $this->assertRejectedBranchPayloadPreservesMainBranch(
                branchName: $case['branchName'],
                actorId: 'owner-alias-'.$label,
                recordedAt: new DateTimeImmutable('2026-06-03 12:30:00', new DateTimeZone('UTC')),
                expectedMessage: $case['expectedMessage'],
            );
        }
    }

    public function test_it_rejects_invalid_historical_branch_payloads_during_replay_without_mutating_the_existing_main_branch(): void
    {
        foreach ([
            'blank' => [
                'branchName' => '   ',
                'expectedMessage' => 'WebsiteProfileBranchProjector requires a non-empty branch name after normalization.',
            ],
            'reserved-main' => [
                'branchName' => "\u{00A0}main\u{00A0}",
                'expectedMessage' => 'WebsiteProfileBranchProjector rejects reserved branch name "main".',
            ],
            'confusable-main' => [
                'branchName' => "m\u{0430}in",
                'expectedMessage' => 'WebsiteProfileBranchProjector only accepts safe ASCII branch names.',
            ],
        ] as $label => $case) {
            $this->assertRejectedHistoricalBranchPayloadPreservesMainBranch(
                branchName: $case['branchName'],
                actorId: 'owner-replay-'.$label,
                recordedAt: new DateTimeImmutable('2026-06-03 12:35:00', new DateTimeZone('UTC')),
                expectedMessage: $case['expectedMessage'],
            );
        }
    }

    public function test_it_rejects_missing_malformed_and_foreign_source_revision_ids_without_mutating_events_or_branch_rows(): void
    {
        foreach ([
            'malformed' => [
                'sourceRevisionId' => 'not-a-uuid',
                'expectedMessage' => 'WebsiteProfileBranchProjector requires a canonical lower-case UUID source revision id.',
                'setup' => null,
            ],
            'missing' => [
                'sourceRevisionId' => (string) Str::uuid7(),
                'expectedMessage' => null,
                'setup' => null,
            ],
            'foreign' => [
                'sourceRevisionId' => null,
                'expectedMessage' => null,
                'setup' => 'foreign-profile',
            ],
        ] as $label => $case) {
            ['profileId' => $profileId, 'revisionId' => $mainRevisionId] = $this->createProjectedProfile(actorId: 'owner-source-'.$label);

            $sourceRevisionId = $case['sourceRevisionId'];
            if ($case['setup'] === 'foreign-profile') {
                ['revisionId' => $sourceRevisionId] = $this->createProjectedProfile(actorId: 'owner-foreign-'.$label);
            }

            $this->assertIsString($sourceRevisionId);

            $expectedMessage = $case['expectedMessage']
                ?? sprintf(
                    'WebsiteProfileBranchProjector requires source revision "%s" to belong to profile "%s".',
                    $sourceRevisionId,
                    $profileId,
                );

            ['queries' => $queries] = $this->captureLoggedQueries(function () use (
                $profileId,
                $sourceRevisionId,
                $expectedMessage,
            ): void {
                try {
                    app(EventStore::class)->append(
                        new WebsiteProfileWasBranched('draft', $sourceRevisionId, ['id' => 'attacker']),
                        ProfileAggregate::TYPE,
                        $profileId,
                        1,
                        new AppendContext(
                            recordedAt: new DateTimeImmutable('2026-06-03 12:40:00', new DateTimeZone('UTC')),
                        ),
                    );

                    $this->fail(sprintf('Expected source revision [%s] to be rejected.', $sourceRevisionId));
                } catch (\LogicException $exception) {
                    $this->assertSame($expectedMessage, $exception->getMessage());
                }
            });

            $this->assertSame(0, count($this->profileBranchTableQueries($queries)));
            $this->assertMainBranchOnly($profileId, $mainRevisionId, [
                'id' => 'owner-source-'.$label,
                'type' => 'tester',
                'label' => 'Projection Test',
            ]);
            $this->assertSame(
                1,
                DB::table('photon_events')
                    ->where('aggregate_type', ProfileAggregate::TYPE)
                    ->where('aggregate_id', $profileId)
                    ->count(),
            );
        }
    }

    /**
     * @return array{profileId: string, revisionId: string}
     */
    private function createProjectedProfile(string $actorId): array
    {
        $created = app(WebsiteProfileManager::class)->createProfile(
            name: 'Projection Test Profile',
            source: WebsiteProfileSource::fromArray(['type' => 'blank']),
            actor: [
                'id' => $actorId,
                'type' => 'tester',
                'label' => 'Projection Test',
            ],
            tree: ['pages' => []],
        );

        return [
            'profileId' => (string) ($created['profile']['id'] ?? ''),
            'revisionId' => (string) ($created['revision']['id'] ?? ''),
        ];
    }

    private function seedProjectedProfileViewWithoutMainBranch(
        string $profileId,
        string $latestRevisionId,
        DateTimeImmutable $recordedAt,
    ): void {
        app(ProjectorContext::class)->applying(static function () use (
            $profileId,
            $latestRevisionId,
            $recordedAt,
        ): void {
            ProfileRevisionView::query()->updateOrCreate(
                ['id' => $latestRevisionId],
                [
                    'profile_id' => $profileId,
                    'branch_name' => 'main',
                    'parents' => [],
                    'message' => 'Seeded revision',
                    'actor' => ['id' => 'seeded-profile-view'],
                    'change_summary' => ['seeded' => true],
                    'tree_hash' => str_repeat('b', 64),
                    'tree' => ['pages' => []],
                    'recorded_at' => $recordedAt,
                    'imported_at' => $recordedAt,
                    'created_at' => $recordedAt,
                    'updated_at' => $recordedAt,
                ],
            );

            ProfileView::query()->updateOrCreate(
                ['id' => $profileId],
                [
                    'key' => 'profile-'.$profileId,
                    'name' => 'Projection Test Profile',
                    'status' => 'draft',
                    'active_branch' => 'main',
                    'main_branch_locked' => false,
                    'source' => ['type' => 'blank'],
                    'meta' => [],
                    'latest_revision_id' => $latestRevisionId,
                    'latest_branch_name' => 'main',
                    'latest_tree' => ['pages' => []],
                    'latest_tree_hash' => str_repeat('a', 64),
                    'latest_recorded_at' => $recordedAt,
                    'latest_imported_at' => $recordedAt,
                    'created_at' => $recordedAt,
                    'updated_at' => $recordedAt,
                ],
            );
        });
    }

    private function assertRejectedBranchPayloadPreservesMainBranch(
        string $branchName,
        string $actorId,
        DateTimeImmutable $recordedAt,
        string $expectedMessage,
    ): void {
        ['profileId' => $profileId, 'revisionId' => $mainRevisionId] = $this->createProjectedProfile(actorId: $actorId);

        DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'main')
            ->update([
                'is_locked' => true,
                'direct_write_policy' => 'forbidden',
                'updated_at' => $recordedAt
                    ->modify('-1 minute')
                    ->setTimezone(new DateTimeZone('UTC'))
                    ->format('Y-m-d H:i:s.u'),
            ]);

        try {
            app(EventStore::class)->append(
                new WebsiteProfileWasBranched($branchName, $mainRevisionId, ['id' => 'attacker']),
                ProfileAggregate::TYPE,
                $profileId,
                1,
                new AppendContext(recordedAt: $recordedAt),
            );

            $this->fail(sprintf('Expected branch payload "%s" to be rejected.', $branchName));
        } catch (\LogicException $exception) {
            $this->assertSame($expectedMessage, $exception->getMessage());
        } finally {
            $this->assertMainBranchOnly($profileId, $mainRevisionId, [
                'id' => $actorId,
                'type' => 'tester',
                'label' => 'Projection Test',
            ], isLocked: true, directWritePolicy: 'forbidden');
            $this->assertSame(
                1,
                DB::table('photon_events')
                    ->where('aggregate_type', ProfileAggregate::TYPE)
                    ->where('aggregate_id', $profileId)
                    ->count(),
            );
        }
    }

    private function assertRejectedHistoricalBranchPayloadPreservesMainBranch(
        string $branchName,
        string $actorId,
        DateTimeImmutable $recordedAt,
        string $expectedMessage,
    ): void {
        ['profileId' => $profileId, 'revisionId' => $mainRevisionId] = $this->createProjectedProfile(actorId: $actorId);

        $projector = app(WebsiteProfileBranchProjector::class);
        $dispatch = new ProjectorDispatchContext(
            releaseId: null,
            aggregateType: ProfileAggregate::TYPE,
            aggregateId: $profileId,
            aggregateVersion: 2,
            recordedAt: $recordedAt,
        );

        try {
            app(ReplayContext::class)->replaying(static function () use (
                $projector,
                $dispatch,
                $branchName,
                $mainRevisionId,
            ): void {
                app(ProjectorContext::class)->dispatching(
                    $dispatch,
                    static function () use ($projector, $branchName, $mainRevisionId): void {
                        $projector->on(
                            new WebsiteProfileWasBranched($branchName, $mainRevisionId, ['id' => 'replay']),
                        );
                    },
                );
            });

            $this->fail(sprintf('Expected historical branch payload "%s" to be rejected during replay.', $branchName));
        } catch (\LogicException $exception) {
            $this->assertSame($expectedMessage, $exception->getMessage());
        } finally {
            $this->assertMainBranchOnly($profileId, $mainRevisionId, [
                'id' => $actorId,
                'type' => 'tester',
                'label' => 'Projection Test',
            ]);
            $this->assertSame(
                1,
                DB::table('photon_events')
                    ->where('aggregate_type', ProfileAggregate::TYPE)
                    ->where('aggregate_id', $profileId)
                    ->count(),
            );
        }
    }

    /**
     * @param  array{id: string, type: string, label: string}  $expectedActor
     */
    private function assertMainBranchOnly(
        string $profileId,
        string $mainRevisionId,
        array $expectedActor,
        bool $isLocked = false,
        string $directWritePolicy = 'allowed',
    ): void {
        $this->assertSame(
            1,
            DB::table('photon_profile_branches')
                ->where('profile_id', $profileId)
                ->count(),
        );
        $this->assertDatabaseHas('photon_profile_branches', [
            'profile_id' => $profileId,
            'name' => 'main',
            'head_revision_id' => $mainRevisionId,
            'created_from_revision_id' => $mainRevisionId,
            'is_main' => true,
            'is_locked' => $isLocked,
            'direct_write_policy' => $directWritePolicy,
        ]);

        $createdBy = DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'main')
            ->value('created_by');

        $this->assertIsString($createdBy);
        $this->assertSame($expectedActor, json_decode($createdBy, true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * @param  callable(): void  $callback
     * @return array{queries: list<array{query: string, bindings: array<int, mixed>, time?: float}>}
     */
    private function captureLoggedQueries(callable $callback): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $callback();

            /** @var list<array{query: string, bindings: array<int, mixed>, time?: float}> $queries */
            $queries = DB::getQueryLog();

            return ['queries' => $queries];
        } finally {
            DB::disableQueryLog();
        }
    }

    /**
     * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
     * @return list<array{query: string, bindings: array<int, mixed>}>
     */
    private function profileBranchTableQueries(array $queries): array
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

    /**
     * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
     * @return list<array{query: string, bindings: array<int, mixed>}>
     */
    private function queriesTouchingTable(array $queries, string $table): array
    {
        $normalizedTable = strtolower($table);
        $pattern = '/(?<![a-z0-9_])'.preg_quote($normalizedTable, '/').'(?![a-z0-9_])/';

        return collect($queries)
            ->filter(fn (array $query): bool => preg_match($pattern, strtolower($query['query'])) === 1)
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
    private function queriesContaining(array $queries, string $fragment): array
    {
        $normalizedFragment = strtolower($fragment);

        return collect($queries)
            ->filter(static fn (array $query): bool => str_contains(strtolower($query['query']), $normalizedFragment))
            ->map(static fn (array $query): array => [
                'query' => strtolower($query['query']),
                'bindings' => $query['bindings'],
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
     */
    private function countQueriesForAppendPathBudget(array $queries): int
    {
        return count($this->queriesContaining($queries, 'pg_advisory_xact_lock'))
            + count($this->queriesTouchingTable($queries, 'photon_event_write_guards'))
            + count($this->queriesTouchingTable($queries, 'photon_event_partitions'))
            + count($this->queriesContaining($queries, 'nextval('))
            + count($this->queriesTouchingTable($queries, 'photon_events'))
            + count($this->queriesTouchingTable($queries, 'event_outbox'))
            + count($this->queriesTouchingTable($queries, 'photon_projector_processed_events'))
            + count($this->queriesTouchingTable($queries, 'photon_profile_revision_views'))
            + count($this->profileBranchTableQueries($queries));
    }

    /**
     * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
     */
    private function countQueriesForReplayProjectionBudget(array $queries): int
    {
        return count($this->queriesTouchingTable($queries, 'photon_projector_processed_events'))
            + count($this->queriesTouchingTable($queries, 'photon_profile_revision_views'))
            + count($this->profileBranchTableQueries($queries));
    }

    /**
     * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
     */
    private function appendPathBudgetDebugMessage(array $queries): string
    {
        return json_encode([
            'count' => $this->countQueriesForAppendPathBudget($queries),
            'advisory' => count($this->queriesContaining($queries, 'pg_advisory_xact_lock')),
            'guards' => count($this->queriesTouchingTable($queries, 'photon_event_write_guards')),
            'partitions' => count($this->queriesTouchingTable($queries, 'photon_event_partitions')),
            'nextval' => count($this->queriesContaining($queries, 'nextval(')),
            'events' => count($this->queriesTouchingTable($queries, 'photon_events')),
            'outbox' => count($this->queriesTouchingTable($queries, 'event_outbox')),
            'processed' => count($this->queriesTouchingTable($queries, 'photon_projector_processed_events')),
            'revisions' => count($this->queriesTouchingTable($queries, 'photon_profile_revision_views')),
            'branches' => count($this->profileBranchTableQueries($queries)),
            'queries' => array_map(
                static fn (array $query): string => strtolower($query['query']),
                $queries,
            ),
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    /**
     * RefreshDatabase wraps the default pgsql connection in a transaction.
     * Switch to a sibling connection pointed at the same database so replay
     * tests can observe transaction starts when the projector has no ambient
     * transaction to reuse.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withUnwrappedDefaultConnection(callable $callback): mixed
    {
        $originalDefault = config('database.default');
        $baseConnection = config('database.connections.pgsql');

        config([
            'database.connections.pgsql_guard' => $baseConnection,
            'database.default' => 'pgsql_guard',
        ]);

        DB::disconnect('pgsql_guard');
        DB::purge('pgsql_guard');
        DB::setDefaultConnection('pgsql_guard');

        try {
            return $callback();
        } finally {
            DB::disconnect('pgsql_guard');
            DB::purge('pgsql_guard');

            if (is_string($originalDefault)) {
                config(['database.default' => $originalDefault]);
                DB::setDefaultConnection($originalDefault);
            }
        }
    }

    private function deleteProjectedProfileArtifacts(string $profileId): void
    {
        $eventIds = DB::table('photon_events')
            ->where('aggregate_type', ProfileAggregate::TYPE)
            ->where('aggregate_id', $profileId)
            ->pluck('event_id')
            ->map(static fn (mixed $eventId): string => (string) $eventId)
            ->all();

        if ($eventIds !== []) {
            DB::table('photon_projector_processed_events')
                ->whereIn('event_id', $eventIds)
                ->delete();
        }

        DB::table('event_outbox')
            ->where('aggregate_type', ProfileAggregate::TYPE)
            ->where('aggregate_id', $profileId)
            ->delete();

        DB::table('photon_event_write_guards')
            ->where('guard_aggregate_type', ProfileAggregate::TYPE)
            ->where('guard_aggregate_id', $profileId)
            ->delete();

        DB::table('photon_events')
            ->where('aggregate_type', ProfileAggregate::TYPE)
            ->where('aggregate_id', $profileId)
            ->delete();

        DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->delete();

        DB::table('photon_profile_revision_views')
            ->where('profile_id', $profileId)
            ->delete();

        DB::table('photon_profile_views')
            ->where('id', $profileId)
            ->delete();
    }
}
