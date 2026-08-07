<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Init\Photon\Authorization\CurrentActorResolver;
use Init\Photon\Filament\Bulk\BulkActionDefinition;
use Init\Photon\Filament\Bulk\BulkActionDispatcher;
use Init\Photon\Filament\Bulk\BulkActionReversibility;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Operations\ClassifiesReversibility;
use Init\Photon\VersionedState\Operations\CompensatingWorkflow;
use Init\Photon\VersionedState\Operations\Events\OperationCompleted;
use Init\Photon\VersionedState\Operations\Events\OperationFailed;
use Init\Photon\VersionedState\Operations\Events\OperationProgress;
use Init\Photon\VersionedState\Operations\Events\OperationStarted;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\Sagas\SagaRegistry;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Validation\SharedValidator;
use Tests\TestCase;

class BulkActionPost extends Model
{
    protected $table = 'bulk_action_posts';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';
}

class ArchiveBulkActionPost extends Command implements ClassifiesReversibility
{
    public function __construct(
        public string $postId,
        public string $reason,
    ) {
        parent::__construct();
    }

    public static function reversibility(): BulkActionReversibility
    {
        return BulkActionReversibility::stateOnly();
    }
}

class RestoreBulkActionPost extends Command implements ClassifiesReversibility
{
    public function __construct(
        public string $postId,
        public string $reason,
    ) {
        parent::__construct();
    }

    public static function reversibility(): BulkActionReversibility
    {
        return BulkActionReversibility::stateOnly();
    }
}

class LegacyArchiveBulkActionPost extends Command
{
    public function __construct(
        public string $postId,
        public string $reason,
    ) {
        parent::__construct();
    }
}

final class BulkActionArchiveCompensationWorkflow extends CompensatingWorkflow {}

class BulkActionAdminActor
{
    public function __construct(
        public string $id = '42',
        public string $name = 'Casey',
    ) {}

    public function getAuthIdentifier(): string
    {
        return $this->id;
    }
}

class BulkActionProbeArchived extends Event
{
    public function __construct(
        public readonly string $postId,
        public readonly string $reason,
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

class FailingOperationProgressProjector extends Projector
{
    protected function applyOperationProgress(OperationProgress $event): void
    {
        throw new \RuntimeException('operation progress projector failed');
    }
}

class BulkActionPostHandler
{
    /**
     * @var array<int, string>
     */
    public static array $reasons = [];

    /**
     * @var array<int, string>
     */
    public static array $commandIds = [];

    /**
     * @var array<int, string>
     */
    public static array $operationIds = [];

    public static bool $failRestoreForPost2 = false;

    public function handle(Command $command): void
    {
        self::$commandIds[] = WorkflowContext::current()?->commandId ?? 'missing';
        self::$operationIds[] = WorkflowContext::current()?->operationId ?? 'missing';

        if ($command instanceof ArchiveBulkActionPost) {
            self::$reasons[] = $command->reason;

            if ($command->postId === 'post-2') {
                throw new \RuntimeException('post-2 rejected');
            }

            $record = BulkActionPost::query()->findOrFail($command->postId);
            $record->update([
                'archived' => 1,
                'reason' => $command->reason,
                'version' => ((int) $record->version) + 1,
            ]);

            app(EventStore::class)->append(
                new BulkActionProbeArchived($command->postId, $command->reason),
                'bulk_action_probe',
                $command->postId,
                0,
            );

            return;
        }

        if ($command instanceof RestoreBulkActionPost) {
            if (self::$failRestoreForPost2 && $command->postId === 'post-2a') {
                throw new \RuntimeException('post-2a restore rejected');
            }

            $record = BulkActionPost::query()->findOrFail($command->postId);
            $record->update([
                'archived' => 0,
                'version' => ((int) $record->version) + 1,
            ]);
        }
    }
}

final class BulkActionDispatcherTest extends TestCase
{
    private function authenticateAdmin(string $id = '42', string $name = 'Casey'): string
    {
        $actor = new BulkActionAdminActor($id, $name);
        Auth::shouldReceive('user')->andReturn($actor);

        return CurrentActorResolver::standardize($actor) ?? throw new \LogicException('Failed to standardize test actor.');
    }

    private function actorContext(?string $actor = null): WorkflowContext
    {
        $resolvedActor = $actor ?? $this->authenticateAdmin();

        return new WorkflowContext(
            correlationId: 'bulk-test-correlation',
            commandId: 'bulk-test-command',
            actor: $resolvedActor,
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('bulk_action_posts', function ($table): void {
            $table->string('id')->primary();
            $table->unsignedInteger('version')->default(0);
            $table->boolean('archived')->default(false);
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        BulkActionPost::query()->create([
            'id' => 'post-1',
            'version' => 1,
            'archived' => 0,
        ]);

        BulkActionPost::query()->create([
            'id' => 'post-2',
            'version' => 1,
            'archived' => 0,
        ]);

        /** @var CommandBus $bus */
        $bus = app(CommandBus::class);
        $bus->register(ArchiveBulkActionPost::class, BulkActionPostHandler::class);
        $bus->register(RestoreBulkActionPost::class, BulkActionPostHandler::class);
        $bus->register(LegacyArchiveBulkActionPost::class, BulkActionPostHandler::class);

        app(EventTypeRegistry::class)->register(BulkActionProbeArchived::class);
        app(SagaRegistry::class)->register(BulkActionArchiveCompensationWorkflow::class);
    }

    protected function tearDown(): void
    {
        BulkActionPostHandler::$reasons = [];
        BulkActionPostHandler::$commandIds = [];
        BulkActionPostHandler::$operationIds = [];
        BulkActionPostHandler::$failRestoreForPost2 = false;

        Schema::dropIfExists('bulk_action_posts');

        parent::tearDown();
    }

    public function test_bulk_dispatcher_maps_modal_input_and_reports_partial_failures(): void
    {
        $definition = BulkActionDefinition::make('archive')
            ->confirmationFields(['reason'])
            ->mapConfirmationToInput(fn (array $modal): array => [
                'reason' => trim((string) $modal['reason']),
            ])
            ->sharedValidator(SharedValidator::for(['reason'])->rules([
                'reason' => ['required', 'string', 'min:3'],
            ]))
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: $input['reason'],
            ))
            ->revertEach(fn (object $record, array $input): Command => new RestoreBulkActionPost(
                postId: (string) $record->getKey(),
                reason: $input['reason'],
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $report = $dispatcher->run(
            $definition,
            BulkActionPost::query()->orderBy('id')->get(),
            ['reason' => '  sunset  '],
            workflowContext: $this->actorContext(),
        );

        $this->assertSame('sunset', $report->input['reason']);
        $this->assertCount(2, $report->results);
        $this->assertSame('passed', $report->results[0]->status);
        $this->assertSame('failed', $report->results[1]->status);
        $this->assertSame('sunset', BulkActionPostHandler::$reasons[0]);
        $this->assertCount(2, array_unique(BulkActionPostHandler::$commandIds));
        $this->assertSame([$report->operationId], array_values(array_unique(BulkActionPostHandler::$operationIds)));

        $this->assertDatabaseHas('bulk_action_posts', [
            'id' => 'post-1',
            'archived' => 1,
            'reason' => 'sunset',
            'version' => 2,
        ]);
        $this->assertDatabaseHas('bulk_action_posts', [
            'id' => 'post-2',
            'archived' => 0,
            'version' => 1,
        ]);
        $this->assertDatabaseHas('operations', [
            'id' => $report->operationId,
            'kind' => 'bulk.archive',
            'status' => Operation::STATUS_FAILED,
            'reversibility' => 'state_only',
        ]);

        $operationEvents = array_map(
            static fn (Event $event): string => $event::class,
            iterator_to_array(app(EventStore::class)->loadByOperation($report->operationId)),
        );

        $this->assertSame([
            OperationStarted::class,
            BulkActionProbeArchived::class,
            OperationProgress::class,
            OperationFailed::class,
        ], $operationEvents);

        $revert = $dispatcher->revert($report->operationId, $this->actorContext());

        $this->assertSame('rejected', $revert->status);
        $this->assertDatabaseHas('bulk_action_posts', [
            'id' => 'post-1',
            'archived' => 1,
            'version' => 2,
        ]);
        $this->assertDatabaseHas('operations', [
            'id' => $report->operationId,
            'status' => Operation::STATUS_FAILED,
        ]);

        $this->assertSame(
            [
                OperationStarted::class,
                BulkActionProbeArchived::class,
                OperationProgress::class,
                OperationFailed::class,
            ],
            array_map(
                static fn (Event $event): string => $event::class,
                iterator_to_array(app(EventStore::class)->loadByOperation($report->operationId)),
            ),
        );

        $this->assertSame(
            sprintf(
                'Operation [%s] does not have any persisted inverse events.',
                $report->operationId,
            ),
            $revert->message,
        );
    }

    public function test_bulk_dispatcher_stops_before_dispatch_when_shared_validator_fails(): void
    {
        $definition = BulkActionDefinition::make('archive')
            ->mapConfirmationToInput(fn (array $modal): array => ['reason' => trim((string) $modal['reason'])])
            ->sharedValidator(SharedValidator::for(['reason'])->rules([
                'reason' => ['required', 'string', 'min:3'],
            ]))
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: $input['reason'],
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $this->expectException(ValidationException::class);

        try {
            $dispatcher->run($definition, BulkActionPost::query()->get(), ['reason' => '  '], workflowContext: $this->actorContext());
        } finally {
            $this->assertSame([], BulkActionPostHandler::$commandIds);
        }
    }

    public function test_bulk_dispatcher_refuses_to_start_while_a_rebuild_lease_is_active(): void
    {
        app(OperationalGuards::class)->create('rebuild-op-1', 'publication', 'v1', 'v2');
        app(OperationalGuards::class)->acquireThrottleLease('rebuild-op-1', 'test-suite');

        $definition = BulkActionDefinition::make('archive')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) ($input['reason'] ?? 'schema rebuild'),
            ));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Bulk operations are throttled');

        app(BulkActionDispatcher::class)->run(
            $definition,
            BulkActionPost::query()->orderBy('id')->get(),
            ['reason' => 'schema rebuild'],
            workflowContext: $this->actorContext(),
        );
    }

    public function test_bulk_dispatcher_rejects_missing_command_classification_before_writing_operation_history(): void
    {
        $definition = BulkActionDefinition::make('archive')
            ->dispatchEach(LegacyArchiveBulkActionPost::class, fn (object $record, array $input): Command => new LegacyArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) ($input['reason'] ?? 'legacy'),
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $this->expectException(\LogicException::class);

        try {
            $dispatcher->run($definition, BulkActionPost::query()->get(), ['reason' => 'legacy'], workflowContext: $this->actorContext());
        } finally {
            $this->assertDatabaseCount('operations', 0);
            $this->assertSame(
                0,
                DB::table(EventStore::TABLE)
                    ->where('aggregate_type', Operation::TYPE)
                    ->count(),
            );
        }
    }

    public function test_bulk_dispatcher_rejects_factory_command_type_drift_before_operation_start(): void
    {
        $definition = BulkActionDefinition::make('archive')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new RestoreBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ))
            ->revertEach(fn (object $record, array $input): Command => new RestoreBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $this->expectException(\LogicException::class);

        try {
            $dispatcher->run($definition, BulkActionPost::query()->get(), ['reason' => 'sunset'], workflowContext: $this->actorContext());
        } finally {
            $this->assertDatabaseCount('operations', 0);
        }
    }

    public function test_bulk_dispatcher_completes_when_every_record_passes(): void
    {
        BulkActionPost::query()->whereKey('post-2')->delete();
        BulkActionPost::query()->create([
            'id' => 'post-2a',
            'version' => 1,
            'archived' => 0,
        ]);

        $definition = BulkActionDefinition::make('archive-success')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ))
            ->revertEach(fn (object $record, array $input): Command => new RestoreBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $report = $dispatcher->run(
            $definition,
            BulkActionPost::query()->whereIn('id', ['post-1', 'post-2a'])->orderBy('id')->get(),
            ['reason' => 'success'],
            workflowContext: $this->actorContext(),
        );

        $this->assertFalse($report->hasFailures());
        $this->assertDatabaseHas('operations', [
            'id' => $report->operationId,
            'kind' => 'bulk.archive-success',
            'status' => Operation::STATUS_COMPLETED,
        ]);

        $this->assertSame([
            OperationStarted::class,
            BulkActionProbeArchived::class,
            BulkActionProbeArchived::class,
            OperationProgress::class,
            OperationCompleted::class,
        ], array_map(
            static fn (Event $event): string => $event::class,
            iterator_to_array(app(EventStore::class)->loadByOperation($report->operationId)),
        ));
    }

    public function test_bulk_dispatcher_revert_is_rejected_until_durable_operation_reverter_exists(): void
    {
        BulkActionPost::query()->whereKey('post-2')->delete();
        BulkActionPost::query()->create([
            'id' => 'post-2a',
            'version' => 1,
            'archived' => 0,
        ]);

        $definition = BulkActionDefinition::make('archive-success')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ))
            ->revertEach(fn (object $record, array $input): Command => new RestoreBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $report = $dispatcher->run(
            $definition,
            BulkActionPost::query()->whereIn('id', ['post-1', 'post-2a'])->orderBy('id')->get(),
            ['reason' => 'success'],
            workflowContext: $this->actorContext(),
        );

        $revert = new BulkActionDispatcher(DB::connection(), app(EventStore::class))
            ->revert($report->operationId, $this->actorContext());

        $this->assertSame('rejected', $revert->status);
        $this->assertDatabaseHas('bulk_action_posts', [
            'id' => 'post-1',
            'archived' => 1,
            'version' => 2,
        ]);
        $this->assertDatabaseHas('bulk_action_posts', [
            'id' => 'post-2a',
            'archived' => 1,
            'version' => 2,
        ]);
        $this->assertDatabaseHas('operations', [
            'id' => $report->operationId,
            'status' => Operation::STATUS_COMPLETED,
        ]);
        $this->assertDatabaseMissing('operations', [
            'kind' => 'bulk-revert.archive-success',
            'parent_operation_id' => $report->operationId,
        ]);
    }

    public function test_bulk_dispatcher_ignores_caller_supplied_workflow_lineage_when_actor_matches_auth(): void
    {
        $resolvedActor = $this->authenticateAdmin();
        $definition = BulkActionDefinition::make('archive')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $parentOperationId = (string) Str::uuid7();

        $report = $dispatcher->run(
            $definition,
            BulkActionPost::query()->whereKey('post-1')->get(),
            ['reason' => 'sunset'],
            workflowContext: new WorkflowContext(
                correlationId: 'forged-correlation',
                commandId: 'forged-command',
                actor: $resolvedActor,
                operationId: $parentOperationId,
            ),
        );

        $operationRow = DB::table('operations')->where('id', $report->operationId)->first();
        $startEventRow = DB::table(EventStore::TABLE)
            ->where('aggregate_type', Operation::TYPE)
            ->where('aggregate_id', $report->operationId)
            ->orderBy('append_order')
            ->first();

        $this->assertNotNull($operationRow);
        $this->assertNotNull($startEventRow);
        $this->assertSame($resolvedActor, $operationRow->actor);
        $this->assertNull($operationRow->parent_operation_id);
        $this->assertNotSame('forged-correlation', $startEventRow->correlation_id);
    }

    public function test_bulk_dispatcher_persists_parent_operation_id_from_trusted_ambient_scope(): void
    {
        $resolvedActor = $this->authenticateAdmin();
        $definition = BulkActionDefinition::make('archive')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $parentOperationId = (string) Str::uuid7();

        $report = WorkflowContext::scope(
            new WorkflowContext(
                correlationId: 'ambient-correlation',
                commandId: 'ambient-command',
                actor: $resolvedActor,
                operationId: $parentOperationId,
            ),
            fn (): mixed => $dispatcher->run(
                $definition,
                BulkActionPost::query()->whereKey('post-1')->get(),
                ['reason' => 'sunset'],
                workflowContext: new WorkflowContext(
                    correlationId: 'explicit-correlation',
                    commandId: 'explicit-command',
                    actor: $resolvedActor,
                    operationId: (string) Str::uuid7(),
                ),
            ),
        );

        $operationRow = DB::table('operations')->where('id', $report->operationId)->first();

        $this->assertNotNull($operationRow);
        $this->assertSame($parentOperationId, $operationRow->parent_operation_id);
    }

    public function test_bulk_dispatcher_allows_state_only_action_without_revert_factory_in_this_slice(): void
    {
        $definition = BulkActionDefinition::make('archive')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $report = $dispatcher->run(
            $definition,
            BulkActionPost::query()->whereKey('post-1')->get(),
            ['reason' => 'sunset'],
            workflowContext: $this->actorContext(),
        );

        $this->assertSame('state_only', DB::table('operations')->where('id', $report->operationId)->value('reversibility'));
    }

    public function test_bulk_dispatcher_persists_compensation_workflow_metadata_for_compensating_actions(): void
    {
        $definition = BulkActionDefinition::make('archive-compensation')
            ->reversibility(BulkActionReversibility::compensating(
                BulkActionArchiveCompensationWorkflow::class,
                'Attempt archive compensation',
            ))
            ->operationDocumentKeys(fn (object $record, array $input): string => 'posts.'.(string) $record->getKey())
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) ($input['reason'] ?? 'sunset'),
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $report = $dispatcher->run(
            $definition,
            BulkActionPost::query()->whereKey('post-1')->get(),
            ['reason' => 'sunset'],
            workflowContext: $this->actorContext(),
        );

        $parameters = json_decode((string) DB::table('operations')->where('id', $report->operationId)->value('parameters'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('compensating', DB::table('operations')->where('id', $report->operationId)->value('reversibility'));
        $this->assertSame([
            'compensation_workflow' => BulkActionArchiveCompensationWorkflow::class,
            'compensation_label' => 'Attempt archive compensation',
        ], $parameters['reversibility_context'] ?? null);
        $this->assertSame([
            'posts.post-1',
        ], $parameters['authorization_document_keys'] ?? null);
    }

    public function test_bulk_dispatcher_persists_irreversible_reason_and_suggested_action(): void
    {
        $definition = BulkActionDefinition::make('archive-irreversible')
            ->reversibility(BulkActionReversibility::irreversible(
                'Messages may already be delivered outside Photon.',
                'Run a follow-up notification that corrects or supersedes the earlier message.',
            ))
            ->operationDocumentKeys(fn (object $record, array $input): string => 'posts.'.(string) $record->getKey())
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) ($input['reason'] ?? 'notify'),
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $report = $dispatcher->run(
            $definition,
            BulkActionPost::query()->whereKey('post-1')->get(),
            ['reason' => 'notify'],
            workflowContext: $this->actorContext(),
        );

        $parameters = json_decode((string) DB::table('operations')->where('id', $report->operationId)->value('parameters'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('irreversible', DB::table('operations')->where('id', $report->operationId)->value('reversibility'));
        $this->assertSame([
            'reason' => 'Messages may already be delivered outside Photon.',
            'suggested_action' => 'Run a follow-up notification that corrects or supersedes the earlier message.',
        ], $parameters['reversibility_context'] ?? null);
        $this->assertSame([
            'posts.post-1',
        ], $parameters['authorization_document_keys'] ?? null);
    }

    public function test_bulk_dispatcher_rejects_guest_execution_without_explicit_workflow_context(): void
    {
        Auth::shouldReceive('user')->andReturn(null);

        $definition = BulkActionDefinition::make('archive')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ))
            ->revertEach(fn (object $record, array $input): Command => new RestoreBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $this->expectException(\LogicException::class);

        try {
            $dispatcher->run($definition, BulkActionPost::query()->get(), ['reason' => 'sunset']);
        } finally {
            $this->assertDatabaseCount('operations', 0);
        }
    }

    public function test_bulk_dispatcher_rejects_explicit_workflow_context_without_actor(): void
    {
        $this->authenticateAdmin();

        $definition = BulkActionDefinition::make('archive')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ))
            ->revertEach(fn (object $record, array $input): Command => new RestoreBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $this->expectException(\LogicException::class);

        try {
            $dispatcher->run(
                $definition,
                BulkActionPost::query()->whereKey('post-1')->get(),
                ['reason' => 'sunset'],
                workflowContext: new WorkflowContext(
                    correlationId: 'spoofed-correlation',
                    commandId: 'spoofed-command',
                    actor: null,
                ),
            );
        } finally {
            $this->assertDatabaseCount('operations', 0);
        }
    }

    public function test_bulk_dispatcher_rejects_explicit_system_actor_override(): void
    {
        $this->authenticateAdmin();

        $definition = BulkActionDefinition::make('archive')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ))
            ->revertEach(fn (object $record, array $input): Command => new RestoreBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $this->expectException(\LogicException::class);

        try {
            $dispatcher->run(
                $definition,
                BulkActionPost::query()->whereKey('post-1')->get(),
                ['reason' => 'sunset'],
                workflowContext: new WorkflowContext(
                    correlationId: 'spoofed-correlation',
                    commandId: 'spoofed-command',
                    actor: 'System',
                ),
            );
        } finally {
            $this->assertDatabaseCount('operations', 0);
        }
    }

    public function test_bulk_dispatcher_rejects_explicit_forged_actor_override_on_run(): void
    {
        $definition = BulkActionDefinition::make('archive-success')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ))
            ->revertEach(fn (object $record, array $input): Command => new RestoreBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));

        $this->authenticateAdmin();
        $forgedActor = CurrentActorResolver::standardize(new BulkActionAdminActor('99', 'Mallory'));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $this->expectException(\LogicException::class);

        try {
            $dispatcher->run(
                $definition,
                BulkActionPost::query()->whereKey('post-1')->get(),
                ['reason' => 'sunset'],
                workflowContext: new WorkflowContext(
                    correlationId: 'spoofed-correlation',
                    commandId: 'spoofed-command',
                    actor: $forgedActor,
                ),
            );
        } finally {
            $this->assertDatabaseCount('operations', 0);
        }
    }

    public function test_bulk_dispatcher_rejects_self_scoped_forged_workflow_context_on_run(): void
    {
        $definition = BulkActionDefinition::make('archive')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));

        $this->authenticateAdmin();
        $ctx = new WorkflowContext(
            correlationId: 'forged-scope-correlation',
            commandId: 'forged-scope-command',
            actor: 'System',
        );

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $this->expectException(\LogicException::class);

        try {
            WorkflowContext::scope($ctx, function () use ($dispatcher, $definition, $ctx): void {
                $dispatcher->run(
                    $definition,
                    BulkActionPost::query()->whereKey('post-1')->get(),
                    ['reason' => 'sunset'],
                    workflowContext: $ctx,
                );
            });
        } finally {
            $this->assertDatabaseCount('operations', 0);
            $this->assertSame(
                0,
                DB::table(EventStore::TABLE)
                    ->whereNotNull('operation_id')
                    ->count(),
            );
        }
    }

    public function test_bulk_dispatcher_rejects_self_scoped_forged_workflow_context_on_revert(): void
    {
        $definition = BulkActionDefinition::make('archive-success')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ))
            ->revertEach(fn (object $record, array $input): Command => new RestoreBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $report = $dispatcher->run(
            $definition,
            BulkActionPost::query()->whereKey('post-1')->get(),
            ['reason' => 'sunset'],
            workflowContext: $this->actorContext(),
        );

        $eventCountBefore = DB::table(EventStore::TABLE)
            ->where('operation_id', $report->operationId)
            ->count();

        $ctx = new WorkflowContext(
            correlationId: 'forged-scope-correlation',
            commandId: 'forged-scope-command',
            actor: 'System',
        );

        $result = WorkflowContext::scope($ctx, function () use ($dispatcher, $report, $ctx) {
            return $dispatcher->revert($report->operationId, $ctx);
        });

        $this->assertSame('rejected', $result->status);
        $this->assertDatabaseHas('bulk_action_posts', [
            'id' => 'post-1',
            'archived' => 1,
            'version' => 2,
        ]);
        $this->assertSame(
            $eventCountBefore,
            DB::table(EventStore::TABLE)
                ->where('operation_id', $report->operationId)
                ->count(),
        );
    }

    public function test_bulk_dispatcher_ignores_forged_ambient_actor_scope_when_no_explicit_context_is_passed(): void
    {
        $resolvedActor = $this->authenticateAdmin();
        $definition = BulkActionDefinition::make('archive')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));
        $forgedActor = CurrentActorResolver::standardize(new BulkActionAdminActor('99', 'Mallory'));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $report = WorkflowContext::scope(
            new WorkflowContext(
                correlationId: 'ambient-forged-correlation',
                commandId: 'ambient-forged-command',
                actor: $forgedActor,
            ),
            fn () => $dispatcher->run(
                $definition,
                BulkActionPost::query()->whereKey('post-1')->get(),
                ['reason' => 'sunset'],
            ),
        );

        $operationRow = DB::table('operations')->where('id', $report->operationId)->first();
        $startEventRow = DB::table(EventStore::TABLE)
            ->where('aggregate_type', Operation::TYPE)
            ->where('aggregate_id', $report->operationId)
            ->orderBy('append_order')
            ->first();

        $this->assertNotNull($operationRow);
        $this->assertNotNull($startEventRow);
        $this->assertSame($resolvedActor, $operationRow->actor);
        $this->assertNotSame($forgedActor, $operationRow->actor);
        $this->assertNotSame('ambient-forged-correlation', $startEventRow->correlation_id);
        $this->assertDatabaseHas('bulk_action_posts', [
            'id' => 'post-1',
            'archived' => 1,
            'version' => 2,
        ]);
    }

    public function test_bulk_dispatcher_rolls_back_record_mutations_when_operation_progress_append_fails(): void
    {
        app(ProjectorRegistry::class)->register(new FailingOperationProgressProjector);

        $definition = BulkActionDefinition::make('archive')
            ->dispatchEach(ArchiveBulkActionPost::class, fn (object $record, array $input): Command => new ArchiveBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ))
            ->revertEach(fn (object $record, array $input): Command => new RestoreBulkActionPost(
                postId: (string) $record->getKey(),
                reason: (string) $input['reason'],
            ));

        /** @var BulkActionDispatcher $dispatcher */
        $dispatcher = app(BulkActionDispatcher::class);

        $this->expectException(\RuntimeException::class);

        try {
            $dispatcher->run(
                $definition,
                BulkActionPost::query()->whereKey('post-1')->get(),
                ['reason' => 'sunset'],
                workflowContext: $this->actorContext(),
            );
        } finally {
            $this->assertDatabaseHas('bulk_action_posts', [
                'id' => 'post-1',
                'archived' => 0,
                'version' => 1,
            ]);
            $this->assertDatabaseCount('operations', 0);
            $this->assertSame(
                0,
                DB::table(EventStore::TABLE)
                    ->where('operation_id', '!=', null)
                    ->count(),
            );
        }
    }
}
