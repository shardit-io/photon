<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Benchmark\Scenarios;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\Jobs\DrainEventOutbox;
use Init\Photon\VersionedState\Async\AsyncProjector;
use Init\Photon\VersionedState\Async\AsyncProjectorRegistry;
use Init\Photon\VersionedState\Benchmark\BenchmarkScenario;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\ReadOnlyProjection;

class ProjectionLagBenchmarkReadModel extends Model
{
    use ReadOnlyProjection;

    protected $table = 'photon_projection_lag_benchmarks';

    protected $guarded = [];

    public $timestamps = false;

    protected $primaryKey = 'aggregate_id';

    public $incrementing = false;

    protected $keyType = 'string';
}

final class ProjectionLagBenchmarked extends Event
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

final class ProjectionLagBenchmarkProjector extends AsyncProjector
{
    public function applyProjectionLagBenchmarked(ProjectionLagBenchmarked $event): void
    {
        $this->once($event, function () use ($event): void {
            ProjectionLagBenchmarkReadModel::query()->updateOrCreate(
                ['aggregate_id' => $event->aggregateId],
                ['last_event_id' => $event->eventId],
            );
        });
    }
}

final class ProjectionLagScenario implements BenchmarkScenario
{
    public function __construct(
        private readonly EventStore $events,
        private readonly EventTypeRegistry $types,
        private readonly AsyncProjectorRegistry $projectors,
    ) {}

    public function id(): string
    {
        return 'projection_lag';
    }

    public function run(): void
    {
        $iterations = (int) config('photon.versioned_state.perf_budget.iterations', 80);
        $this->ensureProbeSurface();

        $previousDispatchSetting = (bool) config('photon.versioned_state.async.dispatch_drain_job', true);
        config(['photon.versioned_state.async.dispatch_drain_job' => false]);

        try {
            for ($i = 0; $i < $iterations; $i++) {
                $aggregateId = (string) Str::uuid7();
                $this->events->append(
                    new ProjectionLagBenchmarked($aggregateId),
                    'photon_projection_lag_benchmark',
                    $aggregateId,
                    0,
                );
            }

            DrainEventOutbox::dispatchSync(limit: max(1, $iterations));
        } finally {
            config(['photon.versioned_state.async.dispatch_drain_job' => $previousDispatchSetting]);
        }
    }

    private function ensureProbeSurface(): void
    {
        $this->types->register(ProjectionLagBenchmarked::class);

        if ($this->projectors->get(ProjectionLagBenchmarkProjector::class) === null) {
            $this->projectors->register(new ProjectionLagBenchmarkProjector);
        }

        if (Schema::hasTable('photon_projection_lag_benchmarks')) {
            return;
        }

        Schema::create('photon_projection_lag_benchmarks', function (Blueprint $table): void {
            $table->uuid('aggregate_id')->primary();
            $table->string('last_event_id');
        });
    }
}
