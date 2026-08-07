<?php

declare(strict_types=1);

namespace Init\Publication\Handlers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Publication\Commands\SendPublicationNotification;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationMutationGuard;
use LogicException;

final class SendPublicationNotificationHandler
{
    public function __construct(
        private readonly PublicationAggregateHydrator $aggregates,
        private readonly PublicationMutationGuard $guard,
    ) {}

    public function handle(SendPublicationNotification $command): void
    {
        $context = WorkflowContext::current();
        $entityCode = $context?->operationId !== null
            && is_string($command->entityCode)
            && $command->entityCode !== ''
                ? $command->entityCode
                : $this->aggregates->resolveEntityCode($command->publicationId);

        if (! is_string($entityCode) || $entityCode === '') {
            throw new LogicException(sprintf(
                'Publication [%s] was not found for notification delivery.',
                $command->publicationId,
            ));
        }

        $actor = $this->guard->authorizeEntity($entityCode);

        DB::table('publication_notification_deliveries')->insert([
            'id' => (string) Str::uuid7(),
            'publication_id' => $command->publicationId,
            'template' => $command->template,
            'operation_id' => $context?->operationId,
            'actor' => $actor,
            'correlation_id' => $context?->correlationId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
