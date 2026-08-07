<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Telemetry\MetricNames;
use Init\Photon\VersionedState\Telemetry\Metrics;
use Init\Photon\VersionedState\Telemetry\NullMetrics;
use Init\Photon\VersionedState\Telemetry\NullTracer;
use Init\Photon\VersionedState\Telemetry\SpanNames;
use Init\Photon\VersionedState\Telemetry\Tracer;

/**
 * Projector base. Subclasses implement `applyXxx(XxxEvent $event)` methods —
 * one per event short class name — to project events into read-side state.
 *
 * Dispatch is LENIENT: missing handlers are silently skipped, in contrast to
 * Aggregate which throws. Projectors observe partial event sets by design
 * (only the subset of events relevant to their read model).
 *
 * project(iterable) opens a ProjectorContext::applying() scope so models that
 * use the ReadOnlyProjection trait can write while the scope is active.
 */
abstract class Projector
{
    public function shouldProject(Event $event, ProjectorDispatchContext $context): bool
    {
        return $context->releaseId === null;
    }

    /**
     * Lenient dispatch by event short class name. No-op when applyXxx is
     * absent or when a same-short-name handler is type-hinted for a different
     * event class. Does NOT toggle ProjectorContext on its own — callers
     * either go through project() or are already inside an applying scope
     * (e.g. the EventStore::append tail call).
     */
    public function on(Event $event): void
    {
        $dispatch = app(ProjectorContext::class)->currentDispatch();

        if ($dispatch !== null && ! $this->shouldProject($event, $dispatch)) {
            return;
        }

        $method = 'apply'.self::shortName($event);

        if (! method_exists($this, $method)) {
            return;
        }

        if (! $this->handlerAcceptsEvent($method, $event)) {
            return;
        }

        $tracer = self::resolveTracer();
        $metrics = self::resolveMetrics();
        $projectorClass = static::class;
        $eventClass = $event::class;

        $start = hrtime(true);
        $outcome = 'ok';

        try {
            $tracer->span(
                SpanNames::PROJECTOR_APPLY,
                [
                    'projector' => $projectorClass,
                    'event.class' => $eventClass,
                ],
                fn () => $this->{$method}($event),
            );
        } catch (\Throwable $e) {
            $outcome = 'error';
            throw $e;
        } finally {
            $elapsed = (hrtime(true) - $start) / 1_000_000_000;
            $metrics->histogram(MetricNames::PROJECTOR_LATENCY, $elapsed, [
                'projector' => $projectorClass,
                'event_class' => $eventClass,
                'outcome' => $outcome,
            ]);
        }
    }

    private static function resolveTracer(): Tracer
    {
        try {
            return app(Tracer::class);
        } catch (\Throwable) {
            return new NullTracer;
        }
    }

    private static function resolveMetrics(): Metrics
    {
        try {
            return app(Metrics::class);
        } catch (\Throwable) {
            return new NullMetrics;
        }
    }

    /**
     * Apply a stream of events under a ProjectorContext::applying() scope.
     * try/finally inside ProjectorContext guarantees the scope releases on
     * exception.
     *
     * @param  iterable<Event>  $events
     */
    public function project(iterable $events): void
    {
        app(ProjectorContext::class)->applying(function () use ($events): void {
            foreach ($events as $event) {
                $this->on($event);
            }
        });
    }

    /**
     * Idempotency helper for replay: execute $work at most once per
     * (projector class, event id) pair.
     *
     * Stores a marker row in photon_projector_processed_events via
     * insertOrIgnore inside a nested transaction. If the marker already
     * exists, $work is skipped and null is returned.
     *
     * Safe to call outside replay — still dedupes — and safe across crashes
     * because the marker is committed inside the same DB::transaction as the
     * EventStore::append (and therefore the projector dispatch) it runs in.
     */
    protected function once(Event $event, Closure $work): mixed
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');

        $inserted = $this->markerConnection()->table('photon_projector_processed_events')->insertOrIgnore([
            'projector' => static::class,
            'event_id' => $event->eventId,
            'processed_at' => $now,
        ]);

        if ($inserted === 0) {
            return null;
        }

        return $work();
    }

    protected function markerConnection(): ConnectionInterface
    {
        return DB::connection();
    }

    /**
     * True when the surrounding scope was opened by ReplayContext::startReplay
     * or ProjectorContext::replaying(). Subclasses guard side-effect branches
     * (mailers, outbound HTTP, queued jobs) on this reader — the underlying
     * flag is the same one ReadOnlyProjection and AssertNoSideEffectsDuringReplay
     * consult, so all three observers see a consistent view.
     */
    protected function isReplaying(): bool
    {
        return app(ProjectorContext::class)->isReplaying();
    }

    private static function shortName(Event $event): string
    {
        $class = $event::class;
        $pos = strrpos($class, '\\');

        return $pos === false ? $class : substr($class, $pos + 1);
    }

    private function handlerAcceptsEvent(string $method, Event $event): bool
    {
        $parameter = (new \ReflectionMethod($this, $method))->getParameters()[0] ?? null;

        if ($parameter === null) {
            return true;
        }

        $type = $parameter->getType();

        if ($type === null) {
            return true;
        }

        return $this->reflectionTypeAcceptsEvent($type, $event);
    }

    private function reflectionTypeAcceptsEvent(\ReflectionType $type, Event $event): bool
    {
        if ($type instanceof \ReflectionNamedType) {
            if ($type->isBuiltin()) {
                return in_array($type->getName(), ['mixed', 'object'], true);
            }

            return $event instanceof ($type->getName());
        }

        if ($type instanceof \ReflectionUnionType) {
            foreach ($type->getTypes() as $member) {
                if ($this->reflectionTypeAcceptsEvent($member, $event)) {
                    return true;
                }
            }

            return false;
        }

        if ($type instanceof \ReflectionIntersectionType) {
            foreach ($type->getTypes() as $member) {
                if (! $this->reflectionTypeAcceptsEvent($member, $event)) {
                    return false;
                }
            }

            return true;
        }

        return true;
    }
}
