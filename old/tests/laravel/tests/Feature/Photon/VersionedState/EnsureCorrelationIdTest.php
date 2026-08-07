<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\Http\EnsureCorrelationId;

function dispatchEnsureCorrelationId(Request $request, CausationContext $ctx, callable $captureScope): Response
{
    $middleware = new EnsureCorrelationId($ctx);

    /** @var Response $response */
    $response = $middleware->handle($request, function () use ($ctx, $captureScope): Response {
        $captureScope($ctx->currentCorrelationId());

        return new Response('ok');
    });

    return $response;
}

it('generates a UUIDv7 when no header is present and exposes it via CausationContext + response header', function (): void {
    $ctx = new CausationContext;
    $insideScope = null;

    $response = dispatchEnsureCorrelationId(Request::create('/probe'), $ctx, function (?string $id) use (&$insideScope): void {
        $insideScope = $id;
    });

    expect($insideScope)->not->toBeNull()
        ->and($insideScope)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/')
        ->and($response->headers->get('X-Correlation-Id'))->toBe($insideScope)
        ->and($ctx->currentCorrelationId())->toBeNull();
});

it('adopts a valid inbound X-Correlation-Id header verbatim', function (): void {
    $ctx = new CausationContext;
    $request = Request::create('/probe');
    $request->headers->set('X-Correlation-Id', '0192f3a4-b5c6-7d8e-9fab-cdef01234567');

    $insideScope = null;

    $response = dispatchEnsureCorrelationId($request, $ctx, function (?string $id) use (&$insideScope): void {
        $insideScope = $id;
    });

    expect($insideScope)->toBe('0192f3a4-b5c6-7d8e-9fab-cdef01234567')
        ->and($response->headers->get('X-Correlation-Id'))->toBe('0192f3a4-b5c6-7d8e-9fab-cdef01234567');
});

it('rejects garbage X-Correlation-Id and generates a fresh UUID instead', function (): void {
    $ctx = new CausationContext;
    $request = Request::create('/probe');
    $request->headers->set('X-Correlation-Id', 'not-a-uuid');

    $insideScope = null;

    $response = dispatchEnsureCorrelationId($request, $ctx, function (?string $id) use (&$insideScope): void {
        $insideScope = $id;
    });

    expect($insideScope)->not->toBe('not-a-uuid')
        ->and($insideScope)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/')
        ->and($response->headers->get('X-Correlation-Id'))->toBe($insideScope);
});

it('rejects whitespace-only X-Correlation-Id', function (): void {
    $ctx = new CausationContext;
    $request = Request::create('/probe');
    $request->headers->set('X-Correlation-Id', '    ');

    $insideScope = null;

    dispatchEnsureCorrelationId($request, $ctx, function (?string $id) use (&$insideScope): void {
        $insideScope = $id;
    });

    expect($insideScope)->not->toBeNull()
        ->and($insideScope)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/');
});

it('closes the correlation scope even if the next callable throws', function (): void {
    $ctx = new CausationContext;
    $middleware = new EnsureCorrelationId($ctx);

    try {
        $middleware->handle(Request::create('/probe'), function (): never {
            throw new RuntimeException('downstream boom');
        });
        expect(false)->toBeTrue('expected RuntimeException to bubble');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('downstream boom');
    }

    expect($ctx->currentCorrelationId())->toBeNull();
});
