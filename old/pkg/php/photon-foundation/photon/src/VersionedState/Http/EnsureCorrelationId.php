<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\CausationContext;
use Symfony\Component\HttpFoundation\Response;

/**
 * Generates / adopts a correlation_id for the request and opens a
 * CausationContext correlation scope for its lifetime, so any command
 * dispatched during the request stamps every produced event with the same
 * correlation_id (Phase 2.12 + ADR-0007).
 *
 * Inbound X-Correlation-Id is trimmed and accepted only if it matches the
 * UUID shape — arbitrary strings would poison the audit log and the future
 * audit UI. Otherwise a fresh Str::uuid7() is generated. The resolved
 * correlation_id is also written back as X-Correlation-Id on the response so
 * the caller (browser, gateway, downstream service) can correlate.
 */
final class EnsureCorrelationId
{
    /**
     * RFC 4122 UUID shape, version 1-8 inclusive — covers v4 (random) and v7
     * (sortable, used by Photon) without locking the contract to a single
     * version.
     */
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';

    public function __construct(private readonly CausationContext $causation) {}

    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = $this->resolveCorrelationId($request);

        return $this->causation->withCorrelation($correlationId, function () use ($request, $next, $correlationId): Response {
            /** @var Response $response */
            $response = $next($request);

            $response->headers->set('X-Correlation-Id', $correlationId);

            return $response;
        });
    }

    private function resolveCorrelationId(Request $request): string
    {
        $header = $request->header('X-Correlation-Id');

        if (is_string($header)) {
            $candidate = trim($header);

            if ($candidate !== '' && preg_match(self::UUID_PATTERN, $candidate) === 1) {
                return strtolower($candidate);
            }
        }

        return (string) Str::uuid7();
    }
}
