<?php

declare(strict_types=1);

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Authorization\CurrentActorResolver;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\Serializer;
use Init\Photon\VersionedState\SnapshotStore;
use Init\Photon\VersionedState\StoredEventHydrator;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\Operations\OperationInverseRegistry;
use Init\Photon\VersionedState\Releases\Commands\CreateRelease;
use Init\Photon\VersionedState\Releases\Commands\PublishRelease;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;
use Init\Photon\VersionedState\Releases\Events\DraftRebased;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;
use Init\Photon\VersionedState\Releases\ReleaseView;
use Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Commands\SavePublicationDraft;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationLivePromoted;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationPayload;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;
use Tests\Support\TestingDatabaseScope;

final class ReleaseE2EFakeTouchedAggregateEvent extends Event
{
    public function __construct(
        public readonly string $aggregateId,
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

function bindReleaseE2eAccess(array $allowedDocumentKeys): void
{
    app()->bind(PhotonAuthorizer::class, static fn (): PhotonAuthorizer => new class($allowedDocumentKeys) implements PhotonAuthorizer
    {
        public function __construct(private readonly array $allowedDocumentKeys) {}

        public function canManage(Request $request, string $documentKey): bool
        {
            return Auth::user() !== null
                && in_array($documentKey, $this->allowedDocumentKeys, true);
        }
    });

    app()->bind(PhotonMutationAccess::class, static fn (): PhotonMutationAccess => new class($allowedDocumentKeys) implements PhotonMutationAccess
    {
        public function __construct(private readonly array $allowedDocumentKeys) {}

        public function authorize(string $documentKey): string
        {
            if (! in_array($documentKey, $this->allowedDocumentKeys, true)) {
                throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
            }

            $actor = CurrentActorResolver::standardize(Auth::user());

            if ($actor === null) {
                throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
            }

            return $actor;
        }
    });
}

function makeReleaseE2eAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    /** @var User $user */
    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

function authenticateReleaseE2eActor(User $user): void
{
    Auth::shouldUse('web');
    auth()->guard('web')->login($user);
    Sanctum::actingAs($user);
    app('request')->setUserResolver(static fn (): User => $user);
}

function releaseE2ePayload(string $title, string $slug, ?string $excerpt = null): array
{
    return PublicationPayload::normalize([
        'primary_locale' => 'en',
        'slug' => $slug,
        'locales' => [
            'en' => [
                'title' => $title,
                'excerpt' => $excerpt,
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

beforeEach(function (): void {
    app()->bind(ConnectionInterface::class, fn () => DB::connection());

    $base = config('database.connections.pgsql');
    config([
        'database.connections.pgsql_release_seed' => $base,
        'database.connections.pgsql_release_assert' => $base,
    ]);
    DB::purge('pgsql_release_seed');
    DB::purge('pgsql_release_assert');
});

it('publishes three staged publications atomically and rebases an open live draft after release publish', function (): void {
    bindReleaseE2eAccess(['releases', 'publications', 'publications.blog']);

    $editor = makeReleaseE2eAdminUser();
    authenticateReleaseE2eActor($editor);

    $bus = app(CommandBus::class);
    $releaseId = (string) Str::uuid7();
    $publicationAId = (string) Str::uuid7();
    $publicationBId = (string) Str::uuid7();
    $publicationCId = (string) Str::uuid7();

    $seedPublication = function (string $publicationId, string $slug, string $title) use ($bus): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: $slug,
            payload: releaseE2ePayload($title, $slug, $title.' excerpt'),
            expectedAggregateVersion: 0,
        ));

        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
    };

    $seedPublication($publicationAId, 'release-e2e-a', 'Live publication A');
    $seedPublication($publicationBId, 'release-e2e-b', 'Live publication B');
    $seedPublication($publicationCId, 'release-e2e-c', 'Live publication C');

    $bus->dispatch(new SavePublicationDraft(
        aggregateId: $publicationAId,
        payload: releaseE2ePayload('Live publication A', 'release-e2e-a', 'Local draft excerpt A'),
        expectedAggregateVersion: 2,
        slug: 'release-e2e-a',
    ));

    $draftVersionBeforePublish = (int) Publication::query()->findOrFail($publicationAId)->draft_aggregate_version;

    $bus->dispatch(new CreateRelease(
        aggregateId: $releaseId,
        name: 'E2E release',
        dependsOnReleaseIds: [],
    ));

    $stagePublication = function (
        string $publicationId,
        string $title,
        string $slug,
        int $expectedVersion,
        ?string $excerpt = null,
    ) use ($bus, $releaseId): void {
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: releaseE2ePayload($title, $slug, $excerpt ?? $title.' excerpt'),
            expectedAggregateVersion: $expectedVersion,
            slug: $slug,
            releaseId: $releaseId,
        ));
    };

    $stagePublication($publicationAId, 'Release publication A', 'release-e2e-a', 0, 'Live publication A excerpt');
    $stagePublication($publicationBId, 'Release publication B', 'release-e2e-b', 0);
    $stagePublication($publicationCId, 'Release publication C', 'release-e2e-c', 0);

    $beforePublish = [
        Publication::query()->findOrFail($publicationAId),
        Publication::query()->findOrFail($publicationBId),
        Publication::query()->findOrFail($publicationCId),
    ];

    expect(PublicationPayload::title($beforePublish[0]->current_payload))->toBe('Live publication A')
        ->and(PublicationPayload::title($beforePublish[1]->current_payload))->toBe('Live publication B')
        ->and(PublicationPayload::title($beforePublish[2]->current_payload))->toBe('Live publication C')
        ->and($beforePublish[0]->release_payload['release_id'] ?? null)->toBe($releaseId)
        ->and($beforePublish[0]->release_payload['payload']['locales']['en']['title'] ?? null)->toBe('Release publication A')
        ->and($beforePublish[1]->release_payload['payload']['locales']['en']['title'] ?? null)->toBe('Release publication B')
        ->and($beforePublish[2]->release_payload['payload']['locales']['en']['title'] ?? null)->toBe('Release publication C');

    $manifest = $bus->dispatch(new PublishRelease(
        aggregateId: $releaseId,
        expectedAggregateVersion: 1,
    ));

    $afterPublishA = Publication::query()->findOrFail($publicationAId);
    $afterPublishB = Publication::query()->findOrFail($publicationBId);
    $afterPublishC = Publication::query()->findOrFail($publicationCId);
    $release = ReleaseView::query()->findOrFail($releaseId);

    expect($manifest->entries())->toHaveCount(3)
        ->and($release->status)->toBe('published')
        ->and(PublicationPayload::title($afterPublishA->current_payload))->toBe('Release publication A')
        ->and(PublicationPayload::title($afterPublishB->current_payload))->toBe('Release publication B')
        ->and(PublicationPayload::title($afterPublishC->current_payload))->toBe('Release publication C')
        ->and(PublicationPayload::title($afterPublishA->draft_payload))->toBe('Live publication A')
        ->and($afterPublishA->draft_stale_since)->not->toBeNull()
        ->and($afterPublishA->release_payload)->toBeNull()
        ->and($afterPublishB->release_payload)->toBeNull()
        ->and($afterPublishC->release_payload)->toBeNull();

    $bus->dispatch(new SavePublicationDraft(
        aggregateId: $publicationAId,
        payload: releaseE2ePayload('Live publication A', 'release-e2e-a', 'Local draft excerpt rebased'),
        expectedAggregateVersion: $draftVersionBeforePublish,
        slug: 'release-e2e-a',
    ));

    $afterRebase = Publication::query()->findOrFail($publicationAId);
    $liveEvents = iterator_to_array(
        app(\Init\Photon\VersionedState\EventStore::class)->loadStream(\Init\Publication\Aggregates\Publication::TYPE, $publicationAId),
        false,
    );
    $eventTypes = collect($liveEvents)->map(fn (object $event): string => $event::class)->all();

    expect(PublicationPayload::title($afterRebase->current_payload))->toBe('Release publication A')
        ->and(PublicationPayload::title($afterRebase->draft_payload))->toBe('Release publication A')
        ->and($afterRebase->draft_payload['locales']['en']['excerpt'] ?? null)->toBe('Local draft excerpt rebased')
        ->and($afterRebase->draft_stale_since)->toBeNull()
        ->and($eventTypes)->toContain(
            PublicationLivePromoted::class,
            DraftMarkedStale::class,
            DraftRebased::class,
            PublicationDraftSaved::class,
        );
});

it('publishes concurrently through the real release command path and appends one stale marker for a shared draft-aware aggregate', function (): void {
    $aggregateType = 'release-stale-fixture';
    $aggregateId = (string) Str::uuid7();
    $releaseAId = (string) Str::uuid7();
    $releaseBId = (string) Str::uuid7();
    $table = 'release_stale_publish_fixtures';

    releaseStaleFixtureTable('pgsql_release_seed', $table);
    releaseStaleFixtureRow('pgsql_release_seed', $table, $aggregateId);
    releaseStaleFixtureRelease('pgsql_release_seed', $releaseAId, $aggregateType, $aggregateId);
    releaseStaleFixtureRelease('pgsql_release_seed', $releaseBId, $aggregateType, $aggregateId);
    releaseStalePrimeAggregateLock($aggregateType, $aggregateId);

    $lock = releaseStaleDraftLockPdo();
    $lock->beginTransaction();
    releaseStaleAcquireAggregateLock($lock, $aggregateType, $aggregateId);

    $first = spawnReleasePublishRunner($releaseAId, $aggregateType, $table);
    $second = spawnReleasePublishRunner($releaseBId, $aggregateType, $table);
    $first->start();
    $second->start();

    usleep(250000);
    $lock->commit();

    $firstPayload = decodeReleasePublishRunnerPayload($first->wait(), $first);
    $secondPayload = decodeReleasePublishRunnerPayload($second->wait(), $second);

    $assert = DB::connection('pgsql_release_assert');

    expect($firstPayload['status'])->toBe('published')
        ->and($secondPayload['status'])->toBe('published')
        ->and((int) $assert->table(EventStore::TABLE)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->where('event_type', DraftMarkedStale::class)
            ->count())->toBe(1)
        ->and($assert->table($table)->where('id', $aggregateId)->value('draft_stale_since'))->not->toBeNull()
        ->and((string) $assert->table('releases')->where('id', $releaseAId)->value('status'))->toBe('published')
        ->and((string) $assert->table('releases')->where('id', $releaseBId)->value('status'))->toBe('published');
});

it('keeps stale draft serialization scoped to aggregate identity so unrelated publishes do not wait', function (): void {
    $aggregateType = 'release-stale-fixture';
    $blockedAggregateId = (string) Str::uuid7();
    $freeAggregateId = (string) Str::uuid7();
    $freeReleaseId = (string) Str::uuid7();
    $table = 'release_stale_publish_fixtures';

    releaseStaleFixtureTable('pgsql_release_seed', $table);
    releaseStaleFixtureRow('pgsql_release_seed', $table, $blockedAggregateId);
    releaseStaleFixtureRow('pgsql_release_seed', $table, $freeAggregateId);
    releaseStaleFixtureRelease('pgsql_release_seed', $freeReleaseId, $aggregateType, $freeAggregateId);
    releaseStalePrimeAggregateLock($aggregateType, $blockedAggregateId);

    $lock = releaseStaleDraftLockPdo();
    $lock->beginTransaction();
    releaseStaleAcquireAggregateLock($lock, $aggregateType, $blockedAggregateId);

    $free = spawnReleasePublishRunner($freeReleaseId, $aggregateType, $table);
    $free->start();
    $freePayload = decodeReleasePublishRunnerPayload($free->wait(), $free);

    $lock->commit();

    $assert = DB::connection('pgsql_release_assert');

    expect($freePayload['status'])->toBe('published')
        ->and((int) $freePayload['duration_ms'])->toBeLessThan(1500)
        ->and((int) $assert->table(EventStore::TABLE)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $freeAggregateId)
            ->where('event_type', DraftMarkedStale::class)
            ->count())->toBe(1);
});

function spawnReleasePublishRunner(
    string $releaseId,
    string $aggregateType,
    string $table,
): Process
{
    $process = new Process(
        [
            PHP_BINARY,
            base_path('tests/Support/Releases/release_stale_draft_mark_runner.php'),
            $releaseId,
            $aggregateType,
            $table,
        ],
        base_path(),
        TestingDatabaseScope::subprocessEnvironment(),
    );
    $process->setTimeout(180);
    $process->setIdleTimeout(0);

    return $process;
}

function releaseStaleFixtureTable(string $connection, string $table): void
{
    DB::connection($connection)->statement(sprintf(
        'CREATE TABLE IF NOT EXISTS "%s" (
            "id" uuid NOT NULL PRIMARY KEY,
            "draft_payload" json NULL,
            "draft_aggregate_version" bigint NULL,
            "draft_base_event_id" uuid NULL,
            "draft_stale_since" timestamp NULL
        )',
        str_replace('"', '""', $table),
    ));
}

function releaseStaleFixtureRow(string $connection, string $table, string $aggregateId): void
{
    DB::connection($connection)->table($table)->updateOrInsert(
        ['id' => $aggregateId],
        [
            'draft_payload' => json_encode(['title' => 'Draft'], JSON_THROW_ON_ERROR),
            'draft_aggregate_version' => 0,
            'draft_base_event_id' => '00000000-0000-0000-0000-000000000001',
            'draft_stale_since' => null,
        ],
    );
}

function releaseStaleFixtureRelease(string $connection, string $releaseId, string $aggregateType, string $aggregateId): void
{
    $store = releaseStaleSeedStore($connection);
    $timestamp = Carbon::now('UTC')->format('Y-m-d H:i:s.u');

    $store->append(
        Release::create('Fixture release '.$releaseId),
        Release::TYPE,
        $releaseId,
        0,
    );

    DB::connection($connection)->table('releases')->updateOrInsert(
        ['id' => $releaseId],
        [
            'name' => 'Fixture release '.$releaseId,
            'status' => Release::STATUS_DRAFT,
            'aggregate_version' => 1,
            'scheduled_for' => null,
            'published_at' => null,
            'published_manifest' => null,
            'cancelled_at' => null,
            'cancellation_reason' => null,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ],
    );

    $store->append(
        new ReleaseE2EFakeTouchedAggregateEvent($aggregateId),
        $aggregateType,
        $aggregateId,
        0,
        new AppendContext(releaseId: $releaseId),
    );
}

function releaseStaleSeedStore(string $connection): EventStore
{
    return new EventStore(
        DB::connection($connection),
        app(Serializer::class),
        app(StoredEventHydrator::class),
        new ProjectorRegistry,
        app(ProjectorContext::class),
        new ReleaseAggregateVersionStore(DB::connection($connection)),
        new SnapshotStore(DB::connection($connection)),
        app(AggregateRegistry::class),
        app(CausationContext::class),
        new OperationInverseRegistry,
        app(PersistedEventSagaStarter::class),
    );
}

function releaseStaleAcquireAggregateLock(PDO $pdo, string $aggregateType, string $aggregateId): void
{
    $statement = $pdo->prepare(<<<'SQL'
        SELECT aggregate_type
        FROM photon_draft_aggregate_locks
        WHERE aggregate_type = ?
          AND aggregate_id = ?
        FOR UPDATE
    SQL);
    $statement->execute([$aggregateType, $aggregateId]);
}

function releaseStalePrimeAggregateLock(string $aggregateType, string $aggregateId): void
{
    $pdo = releaseStaleDraftLockPdo();
    $statement = $pdo->prepare(<<<'SQL'
        INSERT INTO photon_draft_aggregate_locks (aggregate_type, aggregate_id, created_at, updated_at)
        VALUES (?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ON CONFLICT (aggregate_type, aggregate_id)
        DO NOTHING
    SQL);
    $statement->execute([$aggregateType, $aggregateId]);
}

function releaseStaleDraftLockPdo(): PDO
{
    $pdo = new PDO(
        sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            (string) getenv('DB_HOST'),
            (string) getenv('DB_PORT'),
            (string) getenv('DB_DATABASE'),
        ),
        (string) getenv('DB_USERNAME'),
        (string) getenv('DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );

    $schema = (string) (getenv('DB_SCHEMA') ?: getenv('TEST_DB_SCHEMA') ?: 'public');
    $pdo->exec(sprintf('SET search_path TO "%s"', str_replace('"', '""', $schema)));

    return $pdo;
}

/**
 * @return array<string, mixed>
 */
function decodeReleasePublishRunnerPayload(int $exitCode, Process $process): array
{
    expect($exitCode)->toBe(0, $process->getErrorOutput().$process->getOutput());

    $trimmed = trim($process->getOutput());
    $jsonStart = strrpos($trimmed, '{');
    $jsonEnd = strrpos($trimmed, '}');

    if (! is_int($jsonStart) || ! is_int($jsonEnd) || $jsonEnd < $jsonStart) {
        throw new RuntimeException('Release publish runner did not emit a JSON object. STDOUT: '.$process->getOutput().' STDERR: '.$process->getErrorOutput());
    }

    /** @var array<string, mixed> $decoded */
    $decoded = json_decode(substr($trimmed, $jsonStart, ($jsonEnd - $jsonStart) + 1), true, flags: JSON_THROW_ON_ERROR);

    return $decoded;
}
