<?php

declare(strict_types=1);

namespace Tests\Feature\VersionedState\Generator;

use Filament\Panel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Init\Photon\CodeGeneration\Aggregates\GeneratedAggregateRegistryEditor;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Photon\Filament\RootPlugin;
use Init\Photon\Generated\GeneratedAggregateRegistry;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\Audit\AuditCriteria;
use Init\Photon\VersionedState\Audit\ComplianceExporter;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\ProjectionWriteForbiddenException;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\References\ProjectionModelRegistry;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;
use Init\Photon\VersionedState\Sagas\SagaRegistry;
use Init\Photon\VersionedState\SnapshotStore;
use Init\Photon\VersionedState\TimeTravel\AggregateReconstitutor;
use Init\Photon\VersionedState\UpcasterRegistry;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

final class MakeAggregateCommandTest extends TestCase
{
    private string $packageRoot;

    private string $registryPath;

    private string $originalRegistryContents;

    protected function setUp(): void
    {
        parent::setUp();

        $this->packageRoot = dirname(__DIR__, 4);
        $this->registryPath = $this->packageRoot.'/src/Generated/generated_aggregates.php';
        $this->originalRegistryContents = (string) file_get_contents($this->registryPath);
        GeneratedAggregateRegistry::flushDefinitionsCache();
        $this->registerSqliteEventStoreFunctions();
    }

    protected function tearDown(): void
    {
        foreach ([
            'CollisionPost',
            'CorrectionPost',
            'DeniedPost',
            'BrokenRichPost',
            'FullPost',
            'GuardedPost',
            'LegacyCompatPost',
            'MinimalPost',
        ] as $aggregate) {
            $this->cleanupAggregate($aggregate);
        }

        file_put_contents($this->registryPath, $this->originalRegistryContents);
        GeneratedAggregateRegistry::flushDefinitionsCache();

        parent::tearDown();
    }

    public function test_command_rejects_invalid_names_without_writing_files(): void
    {
        $this->artisan('photon:make:aggregate', ['name' => 'bad-name'])
            ->assertExitCode(1);

        $this->assertDirectoryDoesNotExist($this->generatedRoot('bad-name'));
        $this->assertSame($this->originalRegistryContents, (string) file_get_contents($this->registryPath));
    }

    public function test_command_is_atomic_when_any_target_path_already_exists(): void
    {
        $aggregate = 'CollisionPost';
        $upcasterPath = $this->generatedRoot($aggregate).'/Upcasters/'.$aggregate.'CreatedV1ToV2Upcaster.php';

        mkdir(dirname($upcasterPath), 0777, true);
        file_put_contents($upcasterPath, '<?php // collision');

        $this->artisan('photon:make:aggregate', [
            'name' => $aggregate,
            '--tests' => true,
            '--upcaster' => true,
            '--saga' => true,
        ])->assertExitCode(1);

        $this->assertFileExists($upcasterPath);
        $this->assertFileDoesNotExist($this->generatedRoot($aggregate).'/'.$aggregate.'Command.php');
        $this->assertDirectoryDoesNotExist($this->generatedFeatureTestRoot($aggregate));
        $this->assertCount(0, $this->migrationPaths($aggregate));
        $this->assertSame($this->originalRegistryContents, (string) file_get_contents($this->registryPath));
    }

    public function test_full_scaffold_registers_runtime_metadata_and_executes_generated_tests(): void
    {
        $aggregate = 'FullPost';
        $this->allowManaging(['full_post']);
        $this->grantMutationAccess('generated-author');

        $this->artisan('photon:make:aggregate', [
            'name' => $aggregate,
            '--tests' => true,
            '--upcaster' => true,
            '--saga' => true,
        ])->assertExitCode(0);

        $migration = $this->loadGeneratedMigration($aggregate);
        $this->runMigrationUp($aggregate, $migration);
        GeneratedAggregateRegistry::register($this->app);

        $commandClass = 'Init\\Photon\\Generated\\FullPost\\FullPostCommand';
        $aggregateClass = 'Init\\Photon\\Generated\\FullPost\\FullPostAggregate';
        $createdEventClass = 'Init\\Photon\\Generated\\FullPost\\Events\\FullPostCreated';
        $updatedEventClass = 'Init\\Photon\\Generated\\FullPost\\Events\\FullPostUpdated';
        $deletedEventClass = 'Init\\Photon\\Generated\\FullPost\\Events\\FullPostDeleted';
        $correctedEventClass = 'Init\\Photon\\Generated\\FullPost\\Events\\FullPostCorrected';
        $handlerClass = 'Init\\Photon\\Generated\\FullPost\\FullPostCommandHandler';
        $projectorClass = 'Init\\Photon\\Generated\\FullPost\\FullPostProjector';
        $resourceClass = 'Init\\Photon\\Generated\\FullPost\\Filament\\FullPostResource';
        $projectionClass = 'Init\\Photon\\Generated\\FullPost\\FullPostProjection';
        $upcasterClass = 'Init\\Photon\\Generated\\FullPost\\Upcasters\\FullPostCreatedV1ToV2Upcaster';
        $sagaClass = 'Init\\Photon\\Generated\\FullPost\\Sagas\\FullPostSaga';
        $listPageClass = 'Init\\Photon\\Generated\\FullPost\\Filament\\Pages\\ListFullPosts';
        $createPageClass = 'Init\\Photon\\Generated\\FullPost\\Filament\\Pages\\CreateFullPost';
        $editPageClass = 'Init\\Photon\\Generated\\FullPost\\Filament\\Pages\\EditFullPost';
        $aggregateTestClass = 'Tests\\Feature\\VersionedState\\Generated\\FullPost\\FullPostAggregateTest';
        $projectionTestClass = 'Tests\\Feature\\VersionedState\\Generated\\FullPost\\FullPostProjectionTest';
        $correctionTestClass = 'Tests\\Feature\\VersionedState\\Generated\\FullPost\\FullPostCorrectionTest';
        $upcasterTestClass = 'Tests\\VersionedState\\Generated\\FullPost\\FullPostUpcasterTest';

        $eventTypes = app(EventTypeRegistry::class);
        self::assertTrue($eventTypes->isRegistered($createdEventClass));
        self::assertTrue($eventTypes->isRegistered($updatedEventClass));
        self::assertTrue($eventTypes->isRegistered($deletedEventClass));
        self::assertTrue($eventTypes->isRegistered($correctedEventClass));
        self::assertSame(2, $createdEventClass::schemaVersion());

        $handlers = app(CommandBus::class)->registeredHandlers();
        self::assertSame($handlerClass, $handlers[$commandClass] ?? null);

        $projectorClasses = array_map(
            static fn (object $projector): string => $projector::class,
            iterator_to_array(app(ProjectorRegistry::class)->all()),
        );

        self::assertContains($projectorClass, $projectorClasses);
        self::assertSame($aggregateClass, app(AggregateRegistry::class)->classFor('full_post'));
        self::assertSame($projectionClass, app(ProjectionModelRegistry::class)->classFor('full_post'));
        self::assertTrue(app(UpcasterRegistry::class)->hasHop($createdEventClass, 1));
        self::assertTrue(app(SagaRegistry::class)->hasWorkflowClass($sagaClass));

        $definition = app(DraftAwareProjectionRegistry::class)->for('full_post');
        self::assertNotNull($definition);
        self::assertSame('full_posts', $definition?->table);
        self::assertSame($projectionClass, $definition?->projectionClass);

        $manifest = require $this->registryPath;
        self::assertSame($aggregateClass, $manifest['FullPost']['aggregate'] ?? null);
        self::assertSame($resourceClass, $manifest['FullPost']['resource'] ?? null);
        self::assertSame($correctedEventClass, $manifest['FullPost']['events']['corrected'] ?? null);
        self::assertSame($upcasterClass, $manifest['FullPost']['upcasters'][0]['class'] ?? null);
        self::assertSame($sagaClass, $manifest['FullPost']['saga']['workflow'] ?? null);

        $panel = Panel::make()->id('admin')->default();
        RootPlugin::make()->register($panel);
        self::assertContains($resourceClass, $panel->getResources());
        self::assertTrue($resourceClass::canViewAny());
        self::assertTrue($resourceClass::canCreate());

        $pages = $resourceClass::eventSourcedPages();
        self::assertSame($listPageClass, $pages->listPage);
        self::assertSame($createPageClass, $pages->createPage);
        self::assertSame($editPageClass, $pages->editPage);

        foreach ([
            $aggregateClass,
            $resourceClass,
            $listPageClass,
            $createPageClass,
            $editPageClass,
            $aggregateTestClass,
            $projectionTestClass,
            $correctionTestClass,
            $upcasterTestClass,
        ] as $class) {
            self::assertTrue(class_exists($class), sprintf('Expected generated class [%s] to autoload.', $class));
        }

        self::assertFileContains($this->generatedRoot($aggregate).'/'.$aggregate.'Aggregate.php', 'use Init\\Photon\\Sdk\\Aggregate;');
        self::assertFileContains($this->generatedRoot($aggregate).'/'.$aggregate.'Command.php', 'use Init\\Photon\\Sdk\\AggregateCommand;');
        self::assertFileContains($this->generatedRoot($aggregate).'/'.$aggregate.'Command.php', 'use Init\\Photon\\Sdk\\Command;');
        self::assertFileContains($this->generatedRoot($aggregate).'/'.$aggregate.'CommandHandler.php', 'use Init\\Photon\\Sdk\\EventStore;');
        self::assertFileContains($this->generatedRoot($aggregate).'/Events/'.$aggregate.'Created.php', 'use Init\\Photon\\Sdk\\Event;');
        self::assertFileContains($this->generatedRoot($aggregate).'/Events/'.$aggregate.'Corrected.php', 'use Init\\Photon\\Sdk\\CorrectionEvent;');
        self::assertFileContains($this->generatedRoot($aggregate).'/Filament/'.$aggregate.'Resource.php', 'use Init\\Photon\\Sdk\\Command;');
        self::assertFileContains($this->generatedFeatureTestRoot($aggregate).'/'.$aggregate.'AggregateTest.php', 'use Init\\Photon\\Sdk\\Testing\\AggregateTestCase;');
        self::assertFileContains($this->generatedFeatureTestRoot($aggregate).'/'.$aggregate.'ProjectionTest.php', 'use Init\\Photon\\Sdk\\Testing\\ProjectionTestCase;');
        self::assertFileContains($this->generatedFeatureTestRoot($aggregate).'/'.$aggregate.'CorrectionTest.php', 'use Init\\Photon\\Sdk\\Testing\\CorrectionTestCase;');
        self::assertFileContains($this->generatedUpcasterTestRoot($aggregate).'/'.$aggregate.'UpcasterTest.php', 'use Init\\Photon\\Sdk\\Testing\\UpcasterTestCase;');

        $this->assertGeneratedTestsPass([
            $this->generatedFeatureTestRoot($aggregate).'/'.$aggregate.'AggregateTest.php',
            $this->generatedFeatureTestRoot($aggregate).'/'.$aggregate.'ProjectionTest.php',
            $this->generatedFeatureTestRoot($aggregate).'/'.$aggregate.'CorrectionTest.php',
            $this->generatedUpcasterTestRoot($aggregate).'/'.$aggregate.'UpcasterTest.php',
        ]);

        $page = new class
        {
            use DispatchesEventSourcedMutations;

            public static string $resourceBinding;

            public static function getResource(): string
            {
                return self::$resourceBinding;
            }

            public function create(array $data): Model
            {
                return $this->handleRecordCreation($data);
            }

            public function update(Model $record, array $data): Model
            {
                return $this->handleRecordUpdate($record, $data);
            }

            public function delete(Model $record): void
            {
                $this->handleRecordDeletion($record);
            }
        };

        $page::$resourceBinding = $resourceClass;

        $created = $page->create(['title' => 'First']);
        self::assertSame('First', $created->payload['title']);
        self::assertSame(1, $created->version);
        self::assertSame('First', $created->title);

        $updated = $page->update($created, ['title' => 'Second']);
        self::assertSame('Second', $updated->payload['title']);
        self::assertSame(2, $updated->version);

        $page->delete($updated);

        self::assertNull($projectionClass::query()->find($created->getKey()));

        $lastRow = DB::table(EventStore::TABLE)
            ->where('aggregate_type', 'full_post')
            ->where('aggregate_id', $created->getKey())
            ->orderByDesc('append_order')
            ->first();
        self::assertNotNull($lastRow);
        /** @var array<string, mixed> $lastMetadata */
        $lastMetadata = json_decode((string) $lastRow->metadata, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('generated-author', $lastMetadata['actor'] ?? null);
    }

    public function test_base_scaffold_omits_optional_artifacts_and_manifest_keys_without_flags(): void
    {
        $aggregate = 'MinimalPost';

        $this->artisan('photon:make:aggregate', ['name' => $aggregate])
            ->assertExitCode(0);

        $manifest = require $this->registryPath;
        $entry = $manifest[$aggregate] ?? [];

        self::assertIsArray($entry);
        self::assertArrayNotHasKey('upcasters', $entry);
        self::assertArrayNotHasKey('saga', $entry);
        self::assertFileDoesNotExist($this->generatedRoot($aggregate).'/Upcasters/'.$aggregate.'CreatedV1ToV2Upcaster.php');
        self::assertFileDoesNotExist($this->generatedRoot($aggregate).'/Sagas/'.$aggregate.'Saga.php');
        self::assertDirectoryDoesNotExist($this->generatedFeatureTestRoot($aggregate));
        self::assertDirectoryDoesNotExist($this->generatedUpcasterTestRoot($aggregate));
        self::assertSame(1, ('Init\\Photon\\Generated\\'.$aggregate.'\\Events\\'.$aggregate.'Created')::schemaVersion());
    }

    public function test_registry_editor_normalizes_legacy_entries_to_the_rich_shape_while_runtime_skips_unsupported_legacy_classes(): void
    {
        $directory = sys_get_temp_dir().'/photon-generated-editor-'.bin2hex(random_bytes(6));
        mkdir($directory, 0777, true);
        $path = $directory.'/generated_aggregates.php';

        file_put_contents($path, <<<'PHP'
<?php

declare(strict_types=1);

return [
    'LegacyCompatPost' => [
        'aggregate_type' => 'legacy_compat_post',
        'command' => 'Init\\Photon\\Generated\\LegacyCompatPost\\LegacyCompatPostCommand',
        'handler' => 'Init\\Photon\\Generated\\LegacyCompatPost\\LegacyCompatPostCommandHandler',
        'projector' => 'Init\\Photon\\Generated\\LegacyCompatPost\\LegacyCompatPostProjector',
        'created_event' => 'Init\\Photon\\Generated\\LegacyCompatPost\\Events\\LegacyCompatPostCreated',
        'updated_event' => 'Init\\Photon\\Generated\\LegacyCompatPost\\Events\\LegacyCompatPostUpdated',
        'deleted_event' => 'Init\\Photon\\Generated\\LegacyCompatPost\\Events\\LegacyCompatPostDeleted',
        'draft_aware' => [
            'projection' => 'Init\\Photon\\Generated\\LegacyCompatPost\\LegacyCompatPostProjection',
            'table' => 'legacy_compat_posts',
            'primary_key' => 'id',
        ],
    ],
];
PHP);

        $editor = new GeneratedAggregateRegistryEditor;
        $loaded = $editor->load($path);

        self::assertSame('legacy_flat', $loaded['LegacyCompatPost']['__source_shape'] ?? null);
        self::assertSame(
            'Init\\Photon\\Generated\\LegacyCompatPost\\LegacyCompatPostAggregate',
            $loaded['LegacyCompatPost']['aggregate'] ?? null,
        );
        self::assertSame('Init\\Photon\\Generated\\LegacyCompatPost\\LegacyCompatPostProjection', $loaded['LegacyCompatPost']['projection']);
        self::assertSame(
            'Init\\Photon\\Generated\\LegacyCompatPost\\Filament\\LegacyCompatPostResource',
            $loaded['LegacyCompatPost']['resource'] ?? null,
        );
        self::assertSame(
            'Init\\Photon\\Generated\\LegacyCompatPost\\Events\\LegacyCompatPostCorrected',
            $loaded['LegacyCompatPost']['events']['corrected'] ?? null,
        );

        unlink($path);
        rmdir($directory);

        file_put_contents($this->registryPath, <<<'PHP'
<?php

declare(strict_types=1);

return [
    'LegacyCompatPost' => [
        'aggregate_type' => 'legacy_compat_post',
        'command' => 'Init\\Photon\\Generated\\LegacyCompatPost\\LegacyCompatPostCommand',
        'handler' => 'Init\\Photon\\Generated\\LegacyCompatPost\\LegacyCompatPostCommandHandler',
        'projector' => 'Init\\Photon\\Generated\\LegacyCompatPost\\LegacyCompatPostProjector',
        'created_event' => 'Init\\Photon\\Generated\\LegacyCompatPost\\Events\\LegacyCompatPostCreated',
        'updated_event' => 'Init\\Photon\\Generated\\LegacyCompatPost\\Events\\LegacyCompatPostUpdated',
        'deleted_event' => 'Init\\Photon\\Generated\\LegacyCompatPost\\Events\\LegacyCompatPostDeleted',
        'draft_aware' => [
            'projection' => 'Init\\Photon\\Generated\\LegacyCompatPost\\LegacyCompatPostProjection',
            'table' => 'legacy_compat_posts',
            'primary_key' => 'id',
        ],
    ],
];
PHP);

        $this->writeLegacyCompatFixtureFiles();
        GeneratedAggregateRegistry::flushDefinitionsCache();
        GeneratedAggregateRegistry::register($this->app);

        $panel = Panel::make()->id('admin')->default();
        RootPlugin::make()->register($panel);

        self::assertTrue(app(EventTypeRegistry::class)->isRegistered('Init\\Photon\\Generated\\LegacyCompatPost\\Events\\LegacyCompatPostCreated'));
        self::assertSame(
            'Init\\Photon\\Generated\\LegacyCompatPost\\LegacyCompatPostProjection',
            app(ProjectionModelRegistry::class)->classFor('legacy_compat_post'),
        );
        self::assertNull(app(AggregateRegistry::class)->classFor('legacy_compat_post'));
        self::assertSame(
            'Init\\Photon\\Generated\\LegacyCompatPost\\LegacyCompatPostCommandHandler',
            app(CommandBus::class)->registeredHandlers()['Init\\Photon\\Generated\\LegacyCompatPost\\LegacyCompatPostCommand'] ?? null,
        );
        self::assertNotNull(app(DraftAwareProjectionRegistry::class)->for('legacy_compat_post'));
        self::assertNotContains('Init\\Photon\\Generated\\LegacyCompatPost\\Filament\\LegacyCompatPostResource', $panel->getResources());
        self::assertNull(app(AggregateReconstitutor::class)->findCurrent('legacy_compat_post', 'legacy-compat-post-1'));
    }

    public function test_rich_manifest_entries_fail_closed_when_a_required_generated_class_is_missing(): void
    {
        $aggregate = 'BrokenRichPost';
        Log::spy();

        $this->artisan('photon:make:aggregate', ['name' => $aggregate])
            ->assertExitCode(0);

        $manifest = require $this->registryPath;
        $manifest[$aggregate]['projector'] = 'Init\\Photon\\Generated\\BrokenRichPost\\MissingProjector';
        file_put_contents($this->registryPath, app(GeneratedAggregateRegistryEditor::class)->export($manifest));

        GeneratedAggregateRegistry::flushDefinitionsCache();
        GeneratedAggregateRegistry::register($this->app);

        Log::shouldHaveReceived('warning')->once()->withArgs(
            static fn (string $message, array $context): bool => str_contains($message, 'BrokenRichPost')
                && ($context['aggregate'] ?? null) === 'BrokenRichPost'
                && in_array('projector', $context['invalid_components'] ?? [], true),
        );

        self::assertFalse(app(EventTypeRegistry::class)->isRegistered('Init\\Photon\\Generated\\BrokenRichPost\\Events\\BrokenRichPostCreated'));
        self::assertNull(app(AggregateRegistry::class)->classFor('broken_rich_post'));
        self::assertNull(app(ProjectionModelRegistry::class)->classFor('broken_rich_post'));
        self::assertArrayNotHasKey(
            'Init\\Photon\\Generated\\BrokenRichPost\\BrokenRichPostCommand',
            app(CommandBus::class)->registeredHandlers(),
        );
        self::assertNull(app(DraftAwareProjectionRegistry::class)->for('broken_rich_post'));

        $panel = Panel::make()->id('admin')->default();
        RootPlugin::make()->register($panel);

        self::assertNotContains('Init\\Photon\\Generated\\BrokenRichPost\\Filament\\BrokenRichPostResource', $panel->getResources());
    }

    public function test_manifest_rewrite_reloads_the_generated_registry_without_manual_flush(): void
    {
        $aggregate = 'MinimalPost';
        $resourceClass = 'Init\\Photon\\Generated\\MinimalPost\\Filament\\MinimalPostResource';

        $this->artisan('photon:make:aggregate', ['name' => $aggregate])
            ->assertExitCode(0);

        $initialDefinitions = GeneratedAggregateRegistry::validatedDefinitions($this->app);
        self::assertArrayHasKey($aggregate, $initialDefinitions);

        $firstPanel = Panel::make()->id('admin-first')->default();
        RootPlugin::make()->register($firstPanel);
        self::assertContains($resourceClass, $firstPanel->getResources());

        file_put_contents($this->registryPath, <<<'PHP'
<?php

declare(strict_types=1);

return [];
PHP);

        $reloadedDefinitions = GeneratedAggregateRegistry::validatedDefinitions($this->app);
        self::assertArrayNotHasKey($aggregate, $reloadedDefinitions);
        self::assertSame([], GeneratedAggregateRegistry::definitions($this->app));

        $secondPanel = Panel::make()->id('admin-second')->default();
        RootPlugin::make()->register($secondPanel);
        self::assertNotContains($resourceClass, $secondPanel->getResources());
    }

    public function test_generated_correction_event_marks_metadata_and_invalidates_snapshots(): void
    {
        $aggregate = 'CorrectionPost';

        $this->artisan('photon:make:aggregate', ['name' => $aggregate])
            ->assertExitCode(0);

        $this->runMigrationUp($aggregate, $this->loadGeneratedMigration($aggregate));
        GeneratedAggregateRegistry::flushDefinitionsCache();
        GeneratedAggregateRegistry::register($this->app);

        $createdEventClass = 'Init\\Photon\\Generated\\CorrectionPost\\Events\\CorrectionPostCreated';
        $correctedEventClass = 'Init\\Photon\\Generated\\CorrectionPost\\Events\\CorrectionPostCorrected';
        $aggregateId = 'correction-post-1';
        $created = new $createdEventClass($aggregateId, ['title' => 'Typo']);

        app(EventStore::class)->append($created, 'correction_post', $aggregateId, 0);
        app(SnapshotStore::class)->save('correction_post', $aggregateId, 1, ['title' => 'Typo'], 1);

        $corrected = new $correctedEventClass(
            aggregateId: $aggregateId,
            correctedEventId: $created->eventId,
            correctedEventType: $created::class,
            correctedAggregateVersion: 1,
            replacementPayload: ['title' => 'Fixed'],
            reason: 'Fix typo',
        );

        app(EventStore::class)->append($corrected, 'correction_post', $aggregateId, 1);

        $row = DB::table(EventStore::TABLE)
            ->where('event_id', $corrected->eventId)
            ->first();

        self::assertNotNull($row);
        self::assertFalse((bool) $row->bumps_aggregate_version);

        /** @var array<string, mixed> $metadata */
        $metadata = json_decode((string) $row->metadata, true, flags: JSON_THROW_ON_ERROR);
        self::assertTrue((bool) ($metadata['is_correction'] ?? false));
        self::assertSame($created->eventId, $metadata['corrects_event_id'] ?? null);
        self::assertNull(app(SnapshotStore::class)->loadLatestValid('correction_post', $aggregateId));

        $export = app(ComplianceExporter::class)->export(
            new AuditCriteria(aggregateType: 'correction_post', aggregateId: $aggregateId, isCorrection: true),
            'json',
        );

        /** @var list<array<string, mixed>> $exportedRows */
        $exportedRows = json_decode($export->contents(), true, flags: JSON_THROW_ON_ERROR);
        self::assertCount(1, $exportedRows);
        self::assertTrue((bool) ($exportedRows[0]['is_correction'] ?? false));
        self::assertSame($created->eventId, $exportedRows[0]['corrects_event_id'] ?? null);
    }

    public function test_generated_projector_replays_from_the_corrected_stream_instead_of_overwriting_current_state(): void
    {
        $aggregate = 'CorrectionPost';

        $this->artisan('photon:make:aggregate', ['name' => $aggregate])
            ->assertExitCode(0);

        $this->runMigrationUp($aggregate, $this->loadGeneratedMigration($aggregate));
        GeneratedAggregateRegistry::flushDefinitionsCache();
        GeneratedAggregateRegistry::register($this->app);

        $aggregateType = 'correction_post';
        $aggregateId = 'correction-post-replay-1';
        $createdEventClass = 'Init\\Photon\\Generated\\CorrectionPost\\Events\\CorrectionPostCreated';
        $updatedEventClass = 'Init\\Photon\\Generated\\CorrectionPost\\Events\\CorrectionPostUpdated';
        $correctedEventClass = 'Init\\Photon\\Generated\\CorrectionPost\\Events\\CorrectionPostCorrected';
        $projectorClass = 'Init\\Photon\\Generated\\CorrectionPost\\CorrectionPostProjector';
        $projectionClass = 'Init\\Photon\\Generated\\CorrectionPost\\CorrectionPostProjection';
        $eventStore = app(EventStore::class);

        $created = new $createdEventClass($aggregateId, ['title' => 'Original']);
        $updated = new $updatedEventClass($aggregateId, ['title' => 'Current']);

        $eventStore->append($created, $aggregateType, $aggregateId, 0);
        $eventStore->append($updated, $aggregateType, $aggregateId, 1);
        app($projectorClass)->project($eventStore->loadStream($aggregateType, $aggregateId));

        $corrected = new $correctedEventClass(
            aggregateId: $aggregateId,
            correctedEventId: $created->eventId,
            correctedEventType: $created::class,
            correctedAggregateVersion: 1,
            replacementPayload: ['title' => 'Corrected early value'],
            reason: 'Repair the first event',
        );

        $eventStore->append($corrected, $aggregateType, $aggregateId, 2);
        app($projectorClass)->project($eventStore->loadStream($aggregateType, $aggregateId));

        $record = $projectionClass::query()->find($aggregateId);

        self::assertNotNull($record);
        self::assertSame('Current', $record->title);
        self::assertSame(2, $record->version);
    }

    public function test_generated_resource_and_handler_fail_closed_without_manage_access(): void
    {
        $aggregate = 'DeniedPost';

        $this->artisan('photon:make:aggregate', ['name' => $aggregate])
            ->assertExitCode(0);

        $this->runMigrationUp($aggregate, $this->loadGeneratedMigration($aggregate));
        GeneratedAggregateRegistry::flushDefinitionsCache();
        GeneratedAggregateRegistry::register($this->app);

        $resourceClass = 'Init\\Photon\\Generated\\DeniedPost\\Filament\\DeniedPostResource';
        $commandClass = 'Init\\Photon\\Generated\\DeniedPost\\DeniedPostCommand';
        $projectionClass = 'Init\\Photon\\Generated\\DeniedPost\\DeniedPostProjection';

        $this->allowManaging([]);
        $this->denyMutationAccess();

        DB::table('denied_posts')->insert([
            'id' => 'denied-post-1',
            'payload' => json_encode(['title' => 'Secret'], JSON_THROW_ON_ERROR),
            'current_aggregate_version' => 1,
            'draft_payload' => null,
            'draft_aggregate_version' => null,
            'draft_base_event_id' => null,
            'draft_stale_since' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        self::assertFalse($resourceClass::canViewAny());
        self::assertFalse($resourceClass::canCreate());
        self::assertFalse($resourceClass::shouldRegisterNavigation());
        self::assertSame(0, $resourceClass::getEloquentQuery()->count());
        self::assertSame(1, $projectionClass::query()->count());

        $command = $commandClass::create('denied-post-2', ['title' => 'Blocked']);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('You are not allowed to manage [denied_post].');

        app(CommandBus::class)->dispatch($command);
    }

    public function test_generated_migration_rolls_back_and_projection_rejects_direct_writes(): void
    {
        $aggregate = 'GuardedPost';

        $this->artisan('photon:make:aggregate', ['name' => $aggregate])
            ->assertExitCode(0);

        $projectionClass = 'Init\\Photon\\Generated\\GuardedPost\\GuardedPostProjection';
        $migration = $this->loadGeneratedMigration($aggregate);
        $this->runMigrationUp($aggregate, $migration);
        GeneratedAggregateRegistry::flushDefinitionsCache();
        GeneratedAggregateRegistry::register($this->app);

        self::assertTrue(Schema::hasTable('guarded_posts'));
        self::assertTrue(Schema::hasColumns('guarded_posts', [
            'current_aggregate_version',
            'draft_payload',
            'draft_aggregate_version',
            'draft_base_event_id',
            'draft_stale_since',
        ]));

        $projection = new $projectionClass([
            'id' => 'guarded-post-1',
            'payload' => ['title' => 'Blocked'],
        ]);

        try {
            $projection->save();
            self::fail('Expected direct projection writes to be rejected.');
        } catch (ProjectionWriteForbiddenException) {
            self::addToAssertionCount(1);
        }

        $migration->down();
        self::assertFalse(Schema::hasTable('guarded_posts'));
    }

    private function generatedRoot(string $aggregate): string
    {
        return $this->packageRoot.'/src/Generated/'.$aggregate;
    }

    private function generatedFeatureTestRoot(string $aggregate): string
    {
        return $this->packageRoot.'/tests/Feature/VersionedState/Generated/'.$aggregate;
    }

    private function generatedUpcasterTestRoot(string $aggregate): string
    {
        return $this->packageRoot.'/tests/VersionedState/Generated/'.$aggregate;
    }

    /**
     * @return list<string>
     */
    private function migrationPaths(string $aggregate): array
    {
        $table = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $aggregate));
        $table = str_ends_with($table, 's') ? $table.'es' : $table.'s';
        $matches = glob($this->packageRoot.'/database/migrations/*_create_'.$table.'_table.php');

        return $matches === false ? [] : array_values($matches);
    }

    private function singleMigrationPath(string $aggregate): string
    {
        $paths = $this->migrationPaths($aggregate);

        self::assertCount(1, $paths);

        return $paths[0];
    }

    private function loadGeneratedMigration(string $aggregate): object
    {
        /** @var object $migration */
        $migration = require $this->singleMigrationPath($aggregate);

        return $migration;
    }

    private function runMigrationUp(string $aggregate, object $migration): void
    {
        $table = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $aggregate));
        $table = str_ends_with($table, 's') ? $table.'es' : $table.'s';

        if (! Schema::hasTable($table)) {
            $migration->up();
        }
    }

    private function allowManaging(array $documentKeys): void
    {
        app()->instance(PhotonAuthorizer::class, new class($documentKeys) implements PhotonAuthorizer
        {
            /**
             * @param  list<string>  $documentKeys
             */
            public function __construct(private readonly array $documentKeys) {}

            public function canManage(Request $request, string $documentKey): bool
            {
                return in_array($documentKey, $this->documentKeys, true);
            }
        });
    }

    private function grantMutationAccess(string $actor): void
    {
        app()->instance(PhotonMutationAccess::class, new class($actor) implements PhotonMutationAccess
        {
            public function __construct(private readonly string $actor) {}

            public function authorize(string $documentKey): string
            {
                return $this->actor;
            }
        });
    }

    private function denyMutationAccess(): void
    {
        app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
        {
            public function authorize(string $documentKey): string
            {
                throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
            }
        });
    }

    /**
     * @param  list<string>  $files
     */
    private function assertGeneratedTestsPass(array $files): void
    {
        $command = sprintf(
            'cd %s && %s vendor/bin/pest --compact %s 2>&1',
            escapeshellarg($this->packageRoot),
            escapeshellarg(PHP_BINARY),
            implode(' ', array_map('escapeshellarg', $files)),
        );

        exec($command, $output, $exitCode);

        self::assertSame(0, $exitCode, "Generated tests failed:\n".implode("\n", $output));
    }

    private static function assertFileContains(string $path, string $expected): void
    {
        self::assertStringContainsString($expected, (string) file_get_contents($path));
    }

    private function writeLegacyCompatFixtureFiles(): void
    {
        $files = [
            $this->generatedRoot('LegacyCompatPost').'/Events/LegacyCompatPostCreated.php' => <<<'PHP'
<?php

declare(strict_types=1);

namespace Init\Photon\Generated\LegacyCompatPost\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class LegacyCompatPostCreated extends Event
{
    public function __construct(
        public readonly string $aggregateId,
        public readonly array $payload,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
PHP,
            $this->generatedRoot('LegacyCompatPost').'/Events/LegacyCompatPostUpdated.php' => <<<'PHP'
<?php

declare(strict_types=1);

namespace Init\Photon\Generated\LegacyCompatPost\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class LegacyCompatPostUpdated extends Event
{
    public function __construct(
        public readonly string $aggregateId,
        public readonly array $payload,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
PHP,
            $this->generatedRoot('LegacyCompatPost').'/Events/LegacyCompatPostDeleted.php' => <<<'PHP'
<?php

declare(strict_types=1);

namespace Init\Photon\Generated\LegacyCompatPost\Events;

use Init\Photon\VersionedState\Event;

final class LegacyCompatPostDeleted extends Event
{
    public function __construct(
        public readonly string $aggregateId,
        ?string $eventId = null,
    ) {
        parent::__construct($eventId);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
PHP,
            $this->generatedRoot('LegacyCompatPost').'/LegacyCompatPostProjection.php' => <<<'PHP'
<?php

declare(strict_types=1);

namespace Init\Photon\Generated\LegacyCompatPost;

use Illuminate\Database\Eloquent\Model;

final class LegacyCompatPostProjection extends Model
{
    protected $table = 'legacy_compat_posts';
    protected $guarded = [];
    public $incrementing = false;
    protected $keyType = 'string';
}
PHP,
            $this->generatedRoot('LegacyCompatPost').'/LegacyCompatPostCommand.php' => <<<'PHP'
<?php

declare(strict_types=1);

namespace Init\Photon\Generated\LegacyCompatPost;

use Init\Photon\VersionedState\Command;

final class LegacyCompatPostCommand extends Command
{
    public function __construct(
        public readonly string $aggregateId = 'legacy-compat-post-1',
    ) {}

    public function aggregateType(): string
    {
        return 'legacy_compat_post';
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }
}
PHP,
            $this->generatedRoot('LegacyCompatPost').'/LegacyCompatPostCommandHandler.php' => <<<'PHP'
<?php

declare(strict_types=1);

namespace Init\Photon\Generated\LegacyCompatPost;

final class LegacyCompatPostCommandHandler
{
    public function handle(LegacyCompatPostCommand $command): void {}
}
PHP,
            $this->generatedRoot('LegacyCompatPost').'/LegacyCompatPostProjector.php' => <<<'PHP'
<?php

declare(strict_types=1);

namespace Init\Photon\Generated\LegacyCompatPost;

use Init\Photon\VersionedState\Projector;

final class LegacyCompatPostProjector extends Projector {}
PHP,
        ];

        foreach ($files as $path => $contents) {
            $directory = dirname($path);
            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }

            file_put_contents($path, $contents);
        }
    }

    private function cleanupAggregate(string $aggregate): void
    {
        $root = $this->generatedRoot($aggregate);

        if (is_dir($root)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );

            foreach ($iterator as $item) {
                if ($item->isDir()) {
                    rmdir($item->getPathname());
                } else {
                    unlink($item->getPathname());
                }
            }

            rmdir($root);
        }

        foreach ([$this->generatedFeatureTestRoot($aggregate), $this->generatedUpcasterTestRoot($aggregate)] as $testRoot) {
            if (! is_dir($testRoot)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($testRoot, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );

            foreach ($iterator as $item) {
                if ($item->isDir()) {
                    rmdir($item->getPathname());
                } else {
                    unlink($item->getPathname());
                }
            }

            rmdir($testRoot);
        }

        foreach ($this->migrationPaths($aggregate) as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function registerSqliteEventStoreFunctions(): void
    {
        $pdo = $this->app['db']->connection()->getPdo();

        if (! method_exists($pdo, 'sqliteCreateFunction')) {
            return;
        }

        $pdo->sqliteCreateFunction('hashtext', static fn (string $value): int => crc32($value), 1);
        $pdo->sqliteCreateFunction('pg_advisory_xact_lock', static fn (int $value): int => 1, 1);
    }
}
