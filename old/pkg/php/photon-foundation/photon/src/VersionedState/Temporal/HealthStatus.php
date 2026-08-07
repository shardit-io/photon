<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal;

/**
 * Result of WorkflowClient::healthcheck().
 *
 * `Healthy`     — frontend gRPC responded within the timeout.
 * `Unhealthy`   — transport error or non-OK response; reconnect() may recover.
 * `Unconfigured`— no Temporal address configured (dev environments without
 *                 Temporal running); start()/healthcheck() should noop-fail
 *                 with a single one-time degradation log instead of crashing.
 */
enum HealthStatus: string
{
    case Healthy = 'healthy';
    case Unhealthy = 'unhealthy';
    case Unconfigured = 'unconfigured';
}
