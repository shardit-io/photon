<?php

declare(strict_types=1);

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Authorization\CurrentActorResolver;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Filament\Bulk\BulkActionDefinition;
use Init\Photon\Filament\Bulk\BulkActionDispatcher;
use Init\Photon\Filament\Bulk\BulkActionReversibility;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationPayload;
use Spatie\Permission\Models\Role;

it('keeps caller supplied parent operation nesting while child publication events use the bulk operation id', function (): void {
    $user = makeBulkCausalTracingAdminUser();
    $actor = authenticateBulkCausalTracingActor($user);
    bindBulkCausalTracingMutationAccess(['publications', 'publications.blog']);

    $publicationId = (string) Str::uuid7();
    $parentOperationId = (string) Str::uuid7();

    app(CommandBus::class)->dispatch(new CreatePublication(
        aggregateId: $publicationId,
        entityCode: 'blog',
        slug: 'bulk-causal-'.Str::lower(Str::ulid()),
        payload: bulkCausalTracingPayload('Bulk causal tracing publication'),
        expectedAggregateVersion: 0,
    ));

    $definition = BulkActionDefinition::make('publish')
        ->reversibility(BulkActionReversibility::stateOnly())
        ->operationDocumentKeys(fn (object $record, array $input): string => 'publications.'.(string) $record->entity_code)
        ->dispatchEach(PublishPublication::class, fn (object $record, array $input): PublishPublication => new PublishPublication(
            aggregateId: (string) $record->getKey(),
            expectedAggregateVersion: (int) ($record->current_aggregate_version ?? $record->version ?? 0),
        ));

    $report = WorkflowContext::scope(
        new WorkflowContext(
            correlationId: 'bulk-causal-correlation',
            commandId: 'bulk-causal-command',
            actor: $actor,
            operationId: $parentOperationId,
        ),
        fn () => app(BulkActionDispatcher::class)->run(
            $definition,
            Publication::query()->whereKey($publicationId)->get(),
        ),
    );

    $operationRow = DB::table('operations')->where('id', $report->operationId)->first();
    $publishedEventCount = DB::table(EventStore::TABLE)
        ->where('aggregate_type', 'publication')
        ->where('aggregate_id', $publicationId)
        ->where('event_type', PublicationPublished::class)
        ->where('operation_id', $report->operationId)
        ->count();
    $parentTaggedEventCount = DB::table(EventStore::TABLE)
        ->where('aggregate_type', 'publication')
        ->where('aggregate_id', $publicationId)
        ->where('operation_id', $parentOperationId)
        ->count();

    expect($report->operationId)->not->toBe($parentOperationId)
        ->and($operationRow)->not->toBeNull()
        ->and($operationRow->parent_operation_id ?? null)->toBe($parentOperationId)
        ->and($publishedEventCount)->toBe(1)
        ->and($parentTaggedEventCount)->toBe(0)
        ->and(DB::table('operations')->where('id', $report->operationId)->value('status'))->toBe(Operation::STATUS_COMPLETED);
});

it('does not persist a forged parent operation id from an explicit bulk workflow context', function (): void {
    $user = makeBulkCausalTracingAdminUser();
    $actor = authenticateBulkCausalTracingActor($user);
    bindBulkCausalTracingMutationAccess(['publications', 'publications.blog']);

    $publicationId = (string) Str::uuid7();
    $forgedParentOperationId = (string) Str::uuid7();

    app(CommandBus::class)->dispatch(new CreatePublication(
        aggregateId: $publicationId,
        entityCode: 'blog',
        slug: 'bulk-causal-forged-'.Str::lower(Str::ulid()),
        payload: bulkCausalTracingPayload('Bulk causal tracing forged publication'),
        expectedAggregateVersion: 0,
    ));

    $definition = BulkActionDefinition::make('publish-forged')
        ->reversibility(BulkActionReversibility::stateOnly())
        ->operationDocumentKeys(fn (object $record, array $input): string => 'publications.'.(string) $record->entity_code)
        ->dispatchEach(PublishPublication::class, fn (object $record, array $input): PublishPublication => new PublishPublication(
            aggregateId: (string) $record->getKey(),
            expectedAggregateVersion: (int) ($record->current_aggregate_version ?? $record->version ?? 0),
        ));

    $report = app(BulkActionDispatcher::class)->run(
        $definition,
        Publication::query()->whereKey($publicationId)->get(),
        workflowContext: new WorkflowContext(
            correlationId: 'bulk-causal-forged-correlation',
            commandId: 'bulk-causal-forged-command',
            actor: $actor,
            operationId: $forgedParentOperationId,
        ),
    );

    $operationRow = DB::table('operations')->where('id', $report->operationId)->first();

    expect($operationRow)->not->toBeNull()
        ->and($operationRow->parent_operation_id ?? null)->toBeNull()
        ->and(DB::table(EventStore::TABLE)
            ->where('aggregate_type', 'publication')
            ->where('aggregate_id', $publicationId)
            ->where('event_type', PublicationPublished::class)
            ->where('operation_id', $forgedParentOperationId)
            ->count())->toBe(0);
});

function bulkCausalTracingPayload(string $title): array
{
    return PublicationPayload::normalize([
        'primary_locale' => 'en',
        'slug' => Str::slug($title),
        'locales' => [
            'en' => [
                'title' => $title,
                'excerpt' => $title.' excerpt',
                'content' => [
                    'type' => 'doc',
                    'content' => [],
                ],
            ],
        ],
        'meta' => [],
        'published_at' => null,
    ]);
}

function makeBulkCausalTracingAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    /** @var User $user */
    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

function authenticateBulkCausalTracingActor(User $user): string
{
    Auth::shouldUse('web');
    auth()->guard('web')->login($user);
    app('request')->setUserResolver(static fn (): User => $user);

    return CurrentActorResolver::standardize($user)
        ?? throw new RuntimeException('Unable to resolve the authenticated bulk causal tracing actor.');
}

function bindBulkCausalTracingMutationAccess(array $allowedDocumentKeys): void
{
    app()->bind(PhotonMutationAccess::class, static fn (): PhotonMutationAccess => new class($allowedDocumentKeys) implements PhotonMutationAccess
    {
        public function __construct(private readonly array $allowedDocumentKeys) {}

        public function authorize(string $documentKey): string
        {
            if (! in_array($documentKey, $this->allowedDocumentKeys, true)) {
                throw new Illuminate\Auth\Access\AuthorizationException(sprintf(
                    'You are not allowed to manage [%s].',
                    $documentKey,
                ));
            }

            $actor = CurrentActorResolver::standardize(Auth::user());

            if ($actor === null) {
                throw new Illuminate\Auth\Access\AuthorizationException(sprintf(
                    'You are not allowed to manage [%s].',
                    $documentKey,
                ));
            }

            return $actor;
        }
    });
}
