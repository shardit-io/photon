<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

/**
 * Stable span names. Dashboards and the Performance budget merge gate
 * (slice #13) rely on these identifiers — do NOT rename without bumping the
 * dashboard catalog and the gate config in lockstep.
 */
final class SpanNames
{
    public const COMMAND_DISPATCH = 'photon.command.dispatch';
    public const PROJECTOR_APPLY = 'photon.projector.apply';
    public const EVENT_STORE_APPEND = 'photon.event_store.append';
    public const EVENT_STORE_READ = 'photon.event_store.read';
    public const TEMPORAL_WORKFLOW = 'photon.temporal.workflow';

    private function __construct() {}
}
