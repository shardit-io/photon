<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Filament\Bulk\BulkActionDefinition;
use Init\Photon\Filament\Bulk\BulkActionDispatcher;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Operations\OperationReverter;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Commands\SendPublicationNotification;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationPayload;

it('records irreversible publication notification bulk actions and blocks direct revert', function (): void {
    $publicationId = (string) Str::uuid7();
    $actorUser = publicationRequestActor();
    $actor = publicationActorString($actorUser);
    $guard = Auth::guard();

    if (method_exists($guard, 'setUser')) {
        $guard->setUser($actorUser);
    }

    try {
        withPublicationMutationAccess(function () use ($publicationId): void {
            app(CommandBus::class)->dispatch(new CreatePublication(
                aggregateId: $publicationId,
                entityCode: 'blog',
                slug: 'notification-guard-publication',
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
        }, $actor);

        $definition = collect(PublicationResource::bulkActionDefinitions())
            ->first(fn (BulkActionDefinition $definition): bool => $definition->name() === 'send-notification');

        if (! $definition instanceof BulkActionDefinition) {
            throw new LogicException('PublicationResource::bulkActionDefinitions() must expose a send-notification action.');
        }

        $report = withPublicationMutationAccess(
            fn () => app(BulkActionDispatcher::class)->run(
                $definition,
                Publication::query()->whereKey($publicationId)->get(),
                ['template' => 'correction-notice'],
            ),
            $actor,
        );

        $operation = DB::table('operations')->where('id', $report->operationId)->first();
        $parameters = json_decode((string) $operation?->parameters, true, flags: JSON_THROW_ON_ERROR);
        $delivery = DB::table('publication_notification_deliveries')
            ->where('operation_id', $report->operationId)
            ->first();

        expect($report->hasFailures())->toBeFalse()
            ->and($operation)->not->toBeNull()
            ->and($operation?->status)->toBe(Operation::STATUS_COMPLETED)
            ->and($operation?->reversibility)->toBe('irreversible')
            ->and($parameters['template'] ?? null)->toBe('correction-notice')
            ->and($parameters['reversibility_context'] ?? null)->toBe([
                'reason' => 'Messages may already be delivered outside Photon.',
                'suggested_action' => 'Run a follow-up notification that corrects or supersedes the earlier message.',
            ])
            ->and($parameters['authorization_document_keys'] ?? null)->toBe([
                'publications.blog',
            ])
            ->and($delivery)->not->toBeNull()
            ->and($delivery?->publication_id)->toBe($publicationId)
            ->and($delivery?->template)->toBe('correction-notice')
            ->and($delivery?->actor)->toBe($actor);

        expect(fn () => withPublicationMutationAccess(
            fn () => app(OperationReverter::class)->revert(
                $report->operationId,
                new WorkflowContext('corr-publication-guard', 'cmd-publication-guard', actor: $actor),
            ),
            $actor,
        ))->toThrow(
            LogicException::class,
            'This operation is irreversible. Messages may already be delivered outside Photon. Suggested action: Run a follow-up notification that corrects or supersedes the earlier message.',
        );

        expect(DB::table('operations')->where('parent_operation_id', $report->operationId)->count())->toBe(0)
            ->and(DB::table('operations')->where('id', $report->operationId)->value('status'))->toBe(Operation::STATUS_COMPLETED);
    } finally {
        if (method_exists($guard, 'logout')) {
            $guard->logout();
        }
    }
});

it('rejects direct notification dispatch without publication scope', function (): void {
    $publicationId = (string) Str::uuid7();

    withPublicationMutationAccess(function () use ($publicationId): void {
        app(CommandBus::class)->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'notification-denied-publication',
            payload: PublicationPayload::normalize([
                'locales' => [
                    'en' => [
                        'title' => 'Notification Denied Publication',
                        'excerpt' => 'Denied direct dispatch',
                        'content' => [
                            'type' => 'doc',
                            'content' => [],
                        ],
                    ],
                ],
            ]),
            expectedAggregateVersion: 0,
        ));
    });

    expect(fn () => withPublicationRequestMutationAuthorizer(
        fn () => app(CommandBus::class)->dispatch(new SendPublicationNotification(
            publicationId: $publicationId,
            template: 'correction-notice',
        )),
        static fn (string $documentKey): bool => $documentKey === 'operations',
        publicationRequestActor(id: 'notification-denied', name: 'Notification Denied', email: 'notification-denied@example.test'),
    ))->toThrow(AuthorizationException::class, 'You are not allowed to manage publications.');
});

it('records a failed bulk notification attempt when publication scope is denied', function (): void {
    $publicationId = (string) Str::uuid7();

    withPublicationMutationAccess(function () use ($publicationId): void {
        app(CommandBus::class)->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'notification-bulk-denied-publication',
            payload: PublicationPayload::normalize([
                'locales' => [
                    'en' => [
                        'title' => 'Notification Bulk Denied Publication',
                        'excerpt' => 'Denied bulk dispatch',
                        'content' => [
                            'type' => 'doc',
                            'content' => [],
                        ],
                    ],
                ],
            ]),
            expectedAggregateVersion: 0,
        ));
    });

    $definition = collect(PublicationResource::bulkActionDefinitions())
        ->first(fn (BulkActionDefinition $definition): bool => $definition->name() === 'send-notification');

    if (! $definition instanceof BulkActionDefinition) {
        throw new LogicException('PublicationResource::bulkActionDefinitions() must expose a send-notification action.');
    }

    $report = withPublicationRequestMutationAuthorizer(
        fn () => app(BulkActionDispatcher::class)->run(
            $definition,
            Publication::query()->whereKey($publicationId)->get(),
            ['template' => 'correction-notice'],
        ),
        static fn (string $documentKey): bool => $documentKey === 'operations',
        publicationRequestActor(id: 'notification-bulk-denied', name: 'Notification Bulk Denied', email: 'notification-bulk-denied@example.test'),
    );

    expect($report->hasFailures())->toBeTrue()
        ->and(DB::table('operations')->where('id', $report->operationId)->value('status'))->toBe(Operation::STATUS_FAILED)
        ->and(DB::table('publication_notification_deliveries')->where('operation_id', $report->operationId)->count())->toBe(0);
});
