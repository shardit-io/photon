<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Authorization\CurrentActorResolver;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Filament\Bulk\BulkActionDefinition;
use Init\Photon\Filament\Bulk\BulkActionDispatcher;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Operations\OperationReverter;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationPayload;
use LogicException;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Database\Factories\UserFactory;
use Tests\TestCase;

final class IrreversibleGuardTest extends TestCase
{
    public function test_rejects_reverting_irreversible_publication_notification_operations(): void
    {
        $actor = $this->authenticateIrreversibleGuardActor();
        $this->bindIrreversibleGuardMutationAccess(['publications', 'publications.blog']);

        $publicationId = (string) Str::uuid7();

        app(CommandBus::class)->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'notification-guard-publication-'.Str::lower(Str::ulid()),
            payload: PublicationPayload::normalize([
                'locales' => [
                    'en' => [
                        'title' => 'Notification Guard Publication',
                        'excerpt' => 'Guard rail check',
                        'content' => [
                            'type' => 'doc',
                            'content' => [],
                        ],
                    ],
                ],
            ]),
            expectedAggregateVersion: 0,
        ));

        $definition = collect(PublicationResource::bulkActionDefinitions())
            ->first(fn (BulkActionDefinition $definition): bool => $definition->name() === 'send-notification');

        if (! $definition instanceof BulkActionDefinition) {
            throw new LogicException('PublicationResource::bulkActionDefinitions() must expose a send-notification action.');
        }

        $report = app(BulkActionDispatcher::class)->run(
            $definition,
            Publication::query()->whereKey($publicationId)->get(),
            ['template' => 'correction-notice'],
        );

        $operation = DB::table('operations')->where('id', $report->operationId)->first();
        $parameters = json_decode((string) $operation?->parameters, true, flags: JSON_THROW_ON_ERROR);
        $delivery = DB::table('publication_notification_deliveries')
            ->where('operation_id', $report->operationId)
            ->first();

        $this->assertFalse($report->hasFailures());
        $this->assertNotNull($operation);
        $this->assertSame(Operation::STATUS_COMPLETED, $operation?->status);
        $this->assertSame('irreversible', $operation?->reversibility);
        $this->assertSame('correction-notice', $parameters['template'] ?? null);
        $this->assertSame([
            'reason' => 'Messages may already be delivered outside Photon.',
            'suggested_action' => 'Run a follow-up notification that corrects or supersedes the earlier message.',
        ], $parameters['reversibility_context'] ?? null);
        $this->assertSame([
            'publications.blog',
        ], $parameters['authorization_document_keys'] ?? null);
        $this->assertNotNull($delivery);
        $this->assertSame($publicationId, $delivery?->publication_id);
        $this->assertSame('correction-notice', $delivery?->template);
        $this->assertSame($actor, $delivery?->actor);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'This operation is irreversible. Messages may already be delivered outside Photon. Suggested action: Run a follow-up notification that corrects or supersedes the earlier message.',
        );

        try {
            app(OperationReverter::class)->revert(
                $report->operationId,
                new WorkflowContext(
                    '00000000-0000-0000-0000-000000000101',
                    '00000000-0000-0000-0000-000000000102',
                    actor: $actor,
                ),
            );
        } finally {
            $this->assertSame(0, DB::table('operations')->where('parent_operation_id', $report->operationId)->count());
            $this->assertSame(
                Operation::STATUS_COMPLETED,
                DB::table('operations')->where('id', $report->operationId)->value('status'),
            );
        }
    }

    public function test_denies_reverting_publication_operations_when_actor_lacks_publication_scope(): void
    {
        $actor = $this->authenticateIrreversibleGuardActor();
        $this->bindIrreversibleGuardMutationAccess(['publications', 'publications.blog']);

        $publicationId = (string) Str::uuid7();

        app(CommandBus::class)->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'notification-guard-permission-publication-'.Str::lower(Str::ulid()),
            payload: PublicationPayload::normalize([
                'locales' => [
                    'en' => [
                        'title' => 'Notification Guard Permission Publication',
                        'excerpt' => 'Permission guard check',
                        'content' => [
                            'type' => 'doc',
                            'content' => [],
                        ],
                    ],
                ],
            ]),
            expectedAggregateVersion: 0,
        ));

        $definition = collect(PublicationResource::bulkActionDefinitions())
            ->first(fn (BulkActionDefinition $definition): bool => $definition->name() === 'publish');

        if (! $definition instanceof BulkActionDefinition) {
            throw new LogicException('PublicationResource::bulkActionDefinitions() must expose a publish action.');
        }

        $report = app(BulkActionDispatcher::class)->run(
            $definition,
            Publication::query()->whereKey($publicationId)->get(),
        );

        $this->bindIrreversibleGuardMutationAccess(['operations']);
        app()->forgetInstance(OperationReverter::class);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('You are not allowed to manage [publications.blog].');

        try {
            app(OperationReverter::class)->revert(
                $report->operationId,
                new WorkflowContext(
                    '00000000-0000-0000-0000-000000000201',
                    '00000000-0000-0000-0000-000000000202',
                    actor: $actor,
                ),
            );
        } finally {
            $this->assertSame(0, DB::table('operations')->where('parent_operation_id', $report->operationId)->count());
            $this->assertSame(
                Operation::STATUS_COMPLETED,
                DB::table('operations')->where('id', $report->operationId)->value('status'),
            );
        }
    }

    /**
     * @param  list<string>  $allowedDocumentKeys
     */
    private function authenticateIrreversibleGuardActor(): string
    {
        Role::findOrCreate('admin', 'web');

        /** @var User $user */
        $user = UserFactory::new()->create();
        $user->assignRole('admin');

        Auth::shouldUse('web');
        auth()->guard('web')->login($user);
        app('request')->setUserResolver(static fn (): User => $user);

        return CurrentActorResolver::standardize($user)
            ?? throw new RuntimeException('Unable to resolve the authenticated irreversible guard actor.');
    }

    private function bindIrreversibleGuardMutationAccess(array $allowedDocumentKeys): void
    {
        app()->instance(PhotonMutationAccess::class, new class($allowedDocumentKeys) implements PhotonMutationAccess
        {
            /**
             * @param  list<string>  $allowedDocumentKeys
             */
            public function __construct(
                private readonly array $allowedDocumentKeys,
            ) {}

            public function authorize(string $documentKey): string
            {
                if (! in_array($documentKey, $this->allowedDocumentKeys, true)) {
                    throw new AuthorizationException(sprintf(
                        'You are not allowed to manage [%s].',
                        $documentKey,
                    ));
                }

                $actor = CurrentActorResolver::standardize(Auth::user());

                if ($actor === null) {
                    throw new AuthorizationException(sprintf(
                        'You are not allowed to manage [%s].',
                        $documentKey,
                    ));
                }

                return $actor;
            }
        });
    }
}
