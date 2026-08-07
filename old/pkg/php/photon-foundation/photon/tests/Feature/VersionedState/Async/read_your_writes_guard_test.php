<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Async\AggregateStateReadBarrier;
use Init\Photon\VersionedState\Async\MissingReadBarrierException;
use Init\Photon\VersionedState\Async\ReadBarrier;
use Init\Photon\VersionedState\Async\ReadBarrierRegistry;
use Init\Photon\VersionedState\Async\ReadYourWritesGuard;
use Init\Photon\VersionedState\Async\StickyReadStore;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;

class GuardedProfileReadModel extends Model
{
    protected $table = 'guarded_profile_read_models';

    protected $guarded = [];

    public $timestamps = false;

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';
}

final class GuardedProfileCreated extends Event
{
    public function __construct(
        public readonly string $profileId,
        public readonly string $name,
        ?string $eventId = null,
        ?\Init\Photon\VersionedState\EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}

final class CatchUpBarrier implements ReadBarrier
{
    public bool $satisfied = false;

    public int $catchUps = 0;

    public function surface(): string
    {
        return 'publication.search';
    }

    public function hasSatisfied(mixed $subject, string $lastRecordedEventId): bool
    {
        return $this->satisfied;
    }

    public function catchUp(mixed $subject, string $lastRecordedEventId): void
    {
        $this->catchUps++;
        $this->satisfied = true;
    }
}

beforeEach(function (): void {
    Schema::create('guarded_profile_read_models', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->unsignedInteger('version')->default(0);
    });

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(GuardedProfileCreated::class);
});

afterEach(function (): void {
    Schema::dropIfExists('guarded_profile_read_models');
});

it('uses an explicitly registered detail barrier for aggregate-backed reads and clears the sticky token after success', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = (string) Str::uuid7();
    $event = new GuardedProfileCreated($profileId, 'Ada');
    $store->append($event, 'guarded_profile', $profileId, 0);

    GuardedProfileReadModel::query()->create([
        'id' => $profileId,
        'name' => 'Ada',
        'version' => 1,
    ]);

    /** @var ReadBarrierRegistry $registry */
    $registry = app(ReadBarrierRegistry::class);
    $registry->register(new AggregateStateReadBarrier(
        app('db')->connection(),
        'guarded.profile.detail',
        GuardedProfileReadModel::class,
    ));

    $readTypes = [];
    app('events')->listen(QueryExecuted::class, static function (QueryExecuted $event) use (&$readTypes): void {
        if (str_contains($event->sql, 'guarded_profile_read_models')) {
            $readTypes[] = $event->readWriteType;
        }
    });

    /** @var ReadYourWritesGuard $guard */
    $guard = app(ReadYourWritesGuard::class);
    $result = $guard->read(
        'guarded.profile.detail',
        ['id' => $profileId],
        $event->eventId,
        fn () => GuardedProfileReadModel::query()->findOrFail($profileId),
    );

    /** @var StickyReadStore $stickyReads */
    $stickyReads = app(StickyReadStore::class);

    expect($result)->toBeInstanceOf(GuardedProfileReadModel::class)
        ->and($result->name)->toBe('Ada')
        ->and($stickyReads->matches('guarded.profile.detail', ['id' => $profileId], $event->eventId))->toBeFalse()
        ->and($readTypes)->toContain('write');
});

it('falls back to the registered barrier catch-up path after bounded await', function (): void {
    $barrier = new CatchUpBarrier;

    /** @var ReadBarrierRegistry $registry */
    $registry = app(ReadBarrierRegistry::class);
    $registry->register($barrier);

    /** @var ReadYourWritesGuard $guard */
    $guard = new ReadYourWritesGuard($registry, app('db')->connection(), new StickyReadStore, maxAttempts: 1, delayUs: 1);
    $result = $guard->read(
        'publication.search',
        ['query' => 'temporal'],
        'event-1',
        fn () => 'fresh-results',
    );

    expect($result)->toBe('fresh-results')
        ->and($barrier->catchUps)->toBe(1);
});

it('fails explicitly when a named surface has no registered barrier', function (): void {
    /** @var ReadYourWritesGuard $guard */
    $guard = app(ReadYourWritesGuard::class);

    expect(fn () => $guard->read('publication.search', ['query' => 'temporal'], 'event-1', fn () => []))
        ->toThrow(MissingReadBarrierException::class);
});
