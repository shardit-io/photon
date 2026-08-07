<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

/**
 * Stable metric names + units. Same stability contract as SpanNames.
 *
 * EVENTS_APPENDED — counter, dimensions: aggregate_type, outcome
 * WRITE_LATENCY   — histogram, seconds, dimensions: aggregate_type, outcome
 * READ_LATENCY    — histogram, seconds, dimensions: aggregate_type, mode
 *                   ('stream' | 'snapshot' | 'release' | 'operation' | 'correlation')
 * PROJECTION_LAG  — histogram, seconds, dimensions: projector
 * COMMAND_LATENCY — histogram, seconds, dimensions: command_class, outcome
 * PROJECTOR_LATENCY — histogram, seconds, dimensions: projector, event_class, outcome
 * PARTITION_MONTHS — gauge, count, dimensions: state
 * PARTITION_HEALTH — gauge, 1=healthy 0=alarmed
 */
final class MetricNames
{
    public const EVENTS_APPENDED = 'photon.events.appended';
    public const WRITE_LATENCY = 'photon.event_store.write_latency';
    public const READ_LATENCY = 'photon.event_store.read_latency';
    public const COMMAND_LATENCY = 'photon.command.latency';
    public const PROJECTOR_LATENCY = 'photon.projector.latency';
    public const PROJECTION_LAG = 'photon.projection.lag';
    public const PARTITION_MONTHS = 'photon.partitions.months';
    public const PARTITION_HEALTH = 'photon.partitions.health';

    private function __construct() {}
}
