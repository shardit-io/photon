<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Init\Photon\VersionedState\CompositeProjector;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ReplayContext;

final class CompositeProjectorFixtureMembershipReplaced extends Event
{
    /**
     * @param  list<string>  $termIds
     */
    public function __construct(
        public readonly string $publicationId,
        public readonly array $termIds,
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

final class CompositeProjectorFixtureIgnored extends Event
{
    public function __construct(
        public readonly string $publicationId,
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

final class CompositeProjectorFixtureRow extends Model
{
    protected $table = 'composite_projector_fixture_rows';

    protected $primaryKey = 'publication_id';

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'rebuilt_while_replaying' => 'boolean',
    ];
}

final class CompositeProjectorFixtureProjector extends CompositeProjector
{
    /**
     * @var array<string, list<string>>
     */
    public array $snapshots = [];

    public bool $observedReplay = false;

    protected function resolveAffectedProjectionKeys(Event $event): iterable
    {
        if ($event instanceof CompositeProjectorFixtureMembershipReplaced) {
            $this->snapshots[$event->publicationId] = $event->termIds;

            return [$event->publicationId];
        }

        return [];
    }

    protected function rebuildProjectionForKey(int|string $key): void
    {
        $this->observedReplay = app(ReplayContext::class)->isReplaying();

        CompositeProjectorFixtureRow::query()->updateOrCreate(
            ['publication_id' => (string) $key],
            [
                'term_count' => count($this->snapshots[(string) $key] ?? []),
                'rebuilt_while_replaying' => $this->observedReplay,
            ],
        );
    }
}

beforeEach(function (): void {
    Schema::dropIfExists('composite_projector_fixture_rows');

    Schema::create('composite_projector_fixture_rows', function (Blueprint $table): void {
        $table->uuid('publication_id')->primary();
        $table->unsignedInteger('term_count');
        $table->boolean('rebuilt_while_replaying')->default(false);
    });
});

it('ignores unrelated events without opening projector writes', function (): void {
    $projector = new CompositeProjectorFixtureProjector;
    $context = app(ProjectorContext::class);

    expect($context->isApplying())->toBeFalse();

    $projector->on(new CompositeProjectorFixtureIgnored('publication-1'));

    expect($context->isApplying())->toBeFalse()
        ->and(CompositeProjectorFixtureRow::query()->count())->toBe(0);
});

it('dedupes duplicate live deliveries but replays blue-green rebuilds', function (): void {
    $projector = new CompositeProjectorFixtureProjector;
    $event = new CompositeProjectorFixtureMembershipReplaced('publication-1', ['tag-a', 'tag-b']);

    $projector->project([$event]);
    $projector->project([$event]);

    expect(CompositeProjectorFixtureRow::query()->find('publication-1')?->term_count)->toBe(2)
        ->and(CompositeProjectorFixtureRow::query()->count())->toBe(1);

    CompositeProjectorFixtureRow::query()->delete();

    app(ReplayContext::class)->replaying(function () use ($projector, $event): void {
        $projector->project([$event]);
    });

    expect(CompositeProjectorFixtureRow::query()->find('publication-1')?->term_count)->toBe(2)
        ->and(CompositeProjectorFixtureRow::query()->find('publication-1')?->rebuilt_while_replaying)->toBeTrue()
        ->and($projector->observedReplay)->toBeTrue()
        ->and(app(ReplayContext::class)->isReplaying())->toBeFalse();
});
