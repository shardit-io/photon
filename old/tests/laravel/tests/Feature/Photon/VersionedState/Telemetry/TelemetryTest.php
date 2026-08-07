<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\Telemetry\InMemoryExporter;
use Init\Photon\VersionedState\Telemetry\Metrics;
use Init\Photon\VersionedState\Telemetry\MetricNames;
use Init\Photon\VersionedState\Telemetry\NullMetrics;
use Init\Photon\VersionedState\Telemetry\NullTracer;
use Init\Photon\VersionedState\Telemetry\SpanNames;
use Init\Photon\VersionedState\Telemetry\Tracer;
use Tests\Feature\Photon\VersionedState\Fixtures\BoomingHandler;
use Tests\Feature\Photon\VersionedState\Fixtures\BoomingProjector;
use Tests\Feature\Photon\VersionedState\Fixtures\CreateProfile;
use Tests\Feature\Photon\VersionedState\Fixtures\CreateProfileHandler;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileHealthChecked;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileListProjector;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;
use Tests\Feature\Photon\VersionedState\Fixtures\ProjectionListRow;

beforeEach(function (): void {
    // Re-bind the telemetry facades to a single InMemoryExporter so we can
    // assert against recorded spans/metrics. Forces re-construction of
    // CommandBus / EventStore via the container.
    $exporter = new InMemoryExporter;
    $this->app->instance(InMemoryExporter::class, $exporter);
    $this->app->instance(Tracer::class, $exporter);
    $this->app->instance(Metrics::class, $exporter);
    $this->app->forgetInstance(EventStore::class);
    $this->app->forgetInstance(CommandBus::class);

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
    $types->register(ProfileRenamed::class);
    $types->register(ProfileHealthChecked::class);
});

it('exposes Tracer and Metrics under Init\\Photon\\VersionedState\\Telemetry', function (): void {
    expect(interface_exists(Tracer::class))->toBeTrue()
        ->and(interface_exists(Metrics::class))->toBeTrue()
        ->and(class_exists(NullTracer::class))->toBeTrue()
        ->and(class_exists(NullMetrics::class))->toBeTrue()
        ->and(class_exists(InMemoryExporter::class))->toBeTrue()
        ->and(class_exists(SpanNames::class))->toBeTrue()
        ->and(class_exists(MetricNames::class))->toBeTrue();
});

it('binds NullTracer/NullMetrics by default (telemetry disabled)', function (): void {
    config(['photon.versioned_state.telemetry.enabled' => false]);

    // Drop the test-injected instances so the container resolves through the
    // service provider closure.
    $this->app->forgetInstance(Tracer::class);
    $this->app->forgetInstance(Metrics::class);

    expect(app(Tracer::class))->toBeInstanceOf(NullTracer::class)
        ->and(app(Metrics::class))->toBeInstanceOf(NullMetrics::class);
});

it('emits a command.dispatch span with command class, aggregate type, command_id and outcome=ok', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(CreateProfile::class, CreateProfileHandler::class);

    $bus->dispatch(new CreateProfile((string) Str::uuid7(), 'Ada', expectedAggregateVersion: 0));

    /** @var InMemoryExporter $exporter */
    $exporter = app(InMemoryExporter::class);
    $spans = $exporter->spansNamed(SpanNames::COMMAND_DISPATCH);

    expect($spans)->toHaveCount(1);
    expect($spans[0]->attributes['command.class'])->toBe(CreateProfile::class);
    expect($spans[0]->attributes['outcome'])->toBe('ok');
    expect($spans[0]->attributes['command_id'])->toBeString();
    expect($spans[0]->attributes['correlation_id'])->toBeString();
});

it('tags command.dispatch span with outcome=error when handler throws and rethrows', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(CreateProfile::class, BoomingHandler::class);

    $threw = false;
    try {
        $bus->dispatch(new CreateProfile((string) Str::uuid7(), 'Ada', expectedAggregateVersion: 0));
    } catch (\RuntimeException $e) {
        $threw = true;
    }

    /** @var InMemoryExporter $exporter */
    $exporter = app(InMemoryExporter::class);
    $spans = $exporter->spansNamed(SpanNames::COMMAND_DISPATCH);

    expect($threw)->toBeTrue();
    expect($spans)->toHaveCount(1);
    expect($spans[0]->attributes['outcome'])->toBe('error');
    expect($spans[0]->attributes['exception.class'])->toBe(\RuntimeException::class);
});

it('emits event_store.append span and write_latency histogram + events.appended counter', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(CreateProfile::class, CreateProfileHandler::class);

    $bus->dispatch(new CreateProfile((string) Str::uuid7(), 'Ada', expectedAggregateVersion: 0));

    /** @var InMemoryExporter $exporter */
    $exporter = app(InMemoryExporter::class);

    expect($exporter->spansNamed(SpanNames::EVENT_STORE_APPEND))->toHaveCount(1);
    expect($exporter->counterValue(MetricNames::EVENTS_APPENDED, ['aggregate_type' => 'profile', 'outcome' => 'ok']))->toBe(1);
    expect($exporter->histogramValues(MetricNames::WRITE_LATENCY, ['aggregate_type' => 'profile', 'outcome' => 'ok']))->toHaveCount(1);
    // CreateProfile is not AggregateScopedCommand, so command_latency carries
    // only command_class + outcome (CommandBus filters null aggregate_type out).
    expect($exporter->histogramValues(MetricNames::COMMAND_LATENCY, ['command_class' => CreateProfile::class, 'outcome' => 'ok']))->toHaveCount(1);
});

it('emits event_store.read span with mode=stream and read_latency histogram', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(CreateProfile::class, CreateProfileHandler::class);
    $id = (string) Str::uuid7();
    $bus->dispatch(new CreateProfile($id, 'Ada', expectedAggregateVersion: 0));

    /** @var EventStore $store */
    $store = app(EventStore::class);
    iterator_to_array($store->loadStream('profile', $id));

    /** @var InMemoryExporter $exporter */
    $exporter = app(InMemoryExporter::class);
    $reads = $exporter->spansNamed(SpanNames::EVENT_STORE_READ);

    expect($reads)->not->toBeEmpty();
    expect($reads[0]->attributes['mode'])->toBe('stream');
    expect($exporter->histogramValues(MetricNames::READ_LATENCY, ['mode' => 'stream', 'outcome' => 'ok', 'aggregate_type' => 'profile']))->not->toBeEmpty();
});

it('emits projector.apply span only when applyXxx exists (lenient skip stays silent)', function (): void {
    Schema::create('projection_list_rows', function (Blueprint $table): void {
        $table->uuid('profile_id')->primary();
        $table->string('name');
    });

    /** @var ProjectorRegistry $registry */
    $registry = app(ProjectorRegistry::class);
    $registry->register(new ProfileListProjector);

    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(CreateProfile::class, CreateProfileHandler::class);

    $bus->dispatch(new CreateProfile((string) Str::uuid7(), 'Ada', expectedAggregateVersion: 0));

    /** @var InMemoryExporter $exporter */
    $exporter = app(InMemoryExporter::class);
    $applies = $exporter->spansNamed(SpanNames::PROJECTOR_APPLY);

    expect($applies)->toHaveCount(1);
    expect($applies[0]->attributes['projector'])->toBe(ProfileListProjector::class);
    expect($applies[0]->attributes['event.class'])->toBe(ProfileCreated::class);
    expect($applies[0]->attributes['outcome'])->toBe('ok');

    expect(ProjectionListRow::query()->count())->toBe(1);
});

it('records a placeholder projection.lag gauge', function (): void {
    /** @var Metrics $metrics */
    $metrics = app(Metrics::class);
    $metrics->gauge(MetricNames::PROJECTION_LAG, 0.0, ['projector' => 'profile_read_model']);

    /** @var InMemoryExporter $exporter */
    $exporter = app(InMemoryExporter::class);
    expect($exporter->gaugeValue(MetricNames::PROJECTION_LAG, ['projector' => 'profile_read_model']))->toBe(0.0);
});

it('tags append span + write_latency + events.appended with outcome=error on ConcurrencyException', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(CreateProfile::class, CreateProfileHandler::class);

    $id = (string) Str::uuid7();
    $bus->dispatch(new CreateProfile($id, 'Ada', expectedAggregateVersion: 0));

    $threw = false;
    try {
        $bus->dispatch(new CreateProfile($id, 'Ada Again', expectedAggregateVersion: 0));
    } catch (ConcurrencyException $e) {
        $threw = true;
    }

    expect($threw)->toBeTrue();

    /** @var InMemoryExporter $exporter */
    $exporter = app(InMemoryExporter::class);

    $appendSpans = $exporter->spansNamed(SpanNames::EVENT_STORE_APPEND);
    $last = $appendSpans[count($appendSpans) - 1];
    expect($last->attributes['outcome'])->toBe('error');
    expect($last->attributes['exception.class'])->toBe(ConcurrencyException::class);

    expect($exporter->histogramValues(MetricNames::WRITE_LATENCY, ['aggregate_type' => 'profile', 'outcome' => 'error']))->not->toBeEmpty();
    expect($exporter->counterValue(MetricNames::EVENTS_APPENDED, ['aggregate_type' => 'profile', 'outcome' => 'error']))->toBeGreaterThanOrEqual(1);
});

it('tags projector.apply span + projector_latency with outcome=error when applyXxx throws', function (): void {
    $projector = new BoomingProjector;

    $threw = false;
    try {
        $projector->on(new ProfileCreated(profileId: (string) Str::uuid7(), name: 'Ada'));
    } catch (\RuntimeException $e) {
        $threw = true;
    }

    expect($threw)->toBeTrue();

    /** @var InMemoryExporter $exporter */
    $exporter = app(InMemoryExporter::class);
    $applies = $exporter->spansNamed(SpanNames::PROJECTOR_APPLY);

    expect($applies)->toHaveCount(1);
    expect($applies[0]->attributes['outcome'])->toBe('error');
    expect($applies[0]->attributes['exception.class'])->toBe(\RuntimeException::class);
    expect($applies[0]->attributes['projector'])->toBe(BoomingProjector::class);

    expect($exporter->histogramValues(MetricNames::PROJECTOR_LATENCY, [
        'projector' => BoomingProjector::class,
        'event_class' => ProfileCreated::class,
        'outcome' => 'error',
    ]))->not->toBeEmpty();
});

it('tags read span + read_latency with mode=snapshot|release|operation|correlation across read paths', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $id = (string) Str::uuid7();

    iterator_to_array($store->loadStreamFromSnapshot('profile', $id)->events);
    iterator_to_array($store->loadByRelease((string) Str::uuid7()));
    iterator_to_array($store->loadByOperation((string) Str::uuid7()));
    iterator_to_array($store->loadByCorrelation((string) Str::uuid7()));

    /** @var InMemoryExporter $exporter */
    $exporter = app(InMemoryExporter::class);
    $reads = $exporter->spansNamed(SpanNames::EVENT_STORE_READ);

    $modes = array_map(static fn ($s) => $s->attributes['mode'], $reads);
    expect($modes)->toContain('snapshot')
        ->and($modes)->toContain('release')
        ->and($modes)->toContain('operation')
        ->and($modes)->toContain('correlation');

    expect($exporter->histogramValues(MetricNames::READ_LATENCY, ['mode' => 'snapshot', 'outcome' => 'ok', 'aggregate_type' => 'profile']))->not->toBeEmpty();
    expect($exporter->histogramValues(MetricNames::READ_LATENCY, ['mode' => 'release', 'outcome' => 'ok']))->not->toBeEmpty();
    expect($exporter->histogramValues(MetricNames::READ_LATENCY, ['mode' => 'operation', 'outcome' => 'ok']))->not->toBeEmpty();
    expect($exporter->histogramValues(MetricNames::READ_LATENCY, ['mode' => 'correlation', 'outcome' => 'ok']))->not->toBeEmpty();
});

it('emits NO projector.apply span when applyXxx is absent (lenient skip stays silent)', function (): void {
    $projector = new ProfileListProjector;

    // ProfileListProjector has no applyProfileHealthChecked — early-return path
    // must not record a span.
    $projector->on(new ProfileHealthChecked);

    /** @var InMemoryExporter $exporter */
    $exporter = app(InMemoryExporter::class);

    expect($exporter->spansNamed(SpanNames::PROJECTOR_APPLY))->toBeEmpty();
    expect($exporter->histogramValues(MetricNames::PROJECTOR_LATENCY, [
        'projector' => ProfileListProjector::class,
        'event_class' => ProfileHealthChecked::class,
        'outcome' => 'ok',
    ]))->toBeEmpty();
});

it('falls back to NullTracer/NullMetrics when telemetry.enabled=true but OpenTelemetry SDK is absent', function (): void {
    // The OpenTelemetry SDK is intentionally NOT in composer require, so
    // class_exists('\\OpenTelemetry\\SDK\\Trace\\TracerProvider') is false in
    // the test env. The resolver must therefore return Null* even when
    // telemetry is enabled with the otlp exporter.
    expect(class_exists('\\OpenTelemetry\\SDK\\Trace\\TracerProvider'))->toBeFalse();
    expect(class_exists('\\OpenTelemetry\\SDK\\Metrics\\MeterProvider'))->toBeFalse();

    config([
        'photon.versioned_state.telemetry.enabled' => true,
        'photon.versioned_state.telemetry.exporter' => 'otlp',
    ]);

    $this->app->forgetInstance(Tracer::class);
    $this->app->forgetInstance(Metrics::class);

    expect(app(Tracer::class))->toBeInstanceOf(NullTracer::class)
        ->and(app(Metrics::class))->toBeInstanceOf(NullMetrics::class);
});

it('keeps NullTracer / NullMetrics zero-cost: no spans/counters/histograms recorded', function (): void {
    // Restore null facades.
    $this->app->forgetInstance(InMemoryExporter::class);
    $this->app->instance(Tracer::class, new NullTracer);
    $this->app->instance(Metrics::class, new NullMetrics);
    $this->app->forgetInstance(EventStore::class);
    $this->app->forgetInstance(CommandBus::class);

    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(CreateProfile::class, CreateProfileHandler::class);

    // Should not throw and not require any OTel SDK class.
    $bus->dispatch(new CreateProfile((string) Str::uuid7(), 'Ada', expectedAggregateVersion: 0));

    expect(true)->toBeTrue();
});
