<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Authorization\CurrentActorResolver;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Operations\BulkOperationResult;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Operations\OperationReverter;
use Init\Publication\Commands\ImportPublications;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationImportRow;
use Init\Publication\Support\PublicationPayload;
use Spatie\Permission\Models\Role;

it('imports one hundred publications under a single durable operation and reverts them', function (): void {
    $user = makeBulkImportAdminUser();
    authenticateBulkImportActor($user);
    bindBulkImportMutationAccess(['publications', 'publications.blog']);

    $rows = collect(range(1, 100))
        ->map(fn (int $index): PublicationImportRow => new PublicationImportRow(
            rowKey: sprintf('row-%03d', $index),
            aggregateId: (string) Str::uuid7(),
            entityCode: 'blog',
            slug: sprintf('bulk-import-%03d', $index),
            payload: PublicationPayload::normalize([
                'locales' => [
                    'en' => [
                        'title' => sprintf('Bulk import %03d', $index),
                        'excerpt' => sprintf('Excerpt %03d', $index),
                        'content' => [
                            'type' => 'doc',
                            'content' => [],
                        ],
                    ],
                ],
            ]),
        ))
        ->all();

    /** @var BulkOperationResult $result */
    $result = app(CommandBus::class)->dispatch(new ImportPublications($rows));

    expect($result->operationId)->not->toBe('')
        ->and($result->hasFailures())->toBeFalse()
        ->and(Publication::query()->count())->toBe(100)
        ->and(DB::table('operations')->where('id', $result->operationId)->value('status'))->toBe(Operation::STATUS_COMPLETED)
        ->and(DB::table(EventStore::TABLE)
            ->where('operation_id', $result->operationId)
            ->where('event_type', PublicationCreated::class)
            ->count())->toBe(100);

    $childOperationId = app(OperationReverter::class)->revert($result->operationId);

    expect(Publication::query()->count())->toBe(0)
        ->and(DB::table('operations')->where('id', $result->operationId)->value('status'))->toBe(Operation::STATUS_REVERTED)
        ->and(DB::table('operations')->where('id', $childOperationId)->value('parent_operation_id'))->toBe($result->operationId)
        ->and(DB::table('operations')->where('id', $childOperationId)->value('status'))->toBe(Operation::STATUS_COMPLETED)
        ->and(DB::table(EventStore::TABLE)
            ->where('operation_id', $childOperationId)
            ->where('event_type', \Init\Publication\Events\PublicationStateRestored::class)
            ->count())->toBe(100);
});

function makeBulkImportAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    /** @var User $user */
    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

function authenticateBulkImportActor(User $user): void
{
    Auth::shouldUse('web');
    auth()->guard('web')->login($user);
    app('request')->setUserResolver(static fn (): User => $user);
}

function bindBulkImportMutationAccess(array $allowedDocumentKeys): void
{
    app()->bind(PhotonMutationAccess::class, static fn (): PhotonMutationAccess => new class($allowedDocumentKeys) implements PhotonMutationAccess
    {
        public function __construct(
            private readonly array $allowedDocumentKeys,
        ) {}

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
