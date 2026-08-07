<?php

declare(strict_types=1);

use Init\Photon\VersionedState\CausationContext;

it('returns null when no scope is active', function (): void {
    $ctx = new CausationContext;

    expect($ctx->currentCorrelationId())->toBeNull()
        ->and($ctx->currentCommandId())->toBeNull()
        ->and($ctx->currentCausationId())->toBeNull();
});

it('exposes the active correlation_id inside withCorrelation and pops it on exit', function (): void {
    $ctx = new CausationContext;
    $observed = null;

    $ctx->withCorrelation('corr-A', function () use ($ctx, &$observed): void {
        $observed = $ctx->currentCorrelationId();
    });

    expect($observed)->toBe('corr-A')
        ->and($ctx->currentCorrelationId())->toBeNull();
});

it('exposes the active command_id inside withCommand and pops it on exit', function (): void {
    $ctx = new CausationContext;
    $observed = null;

    $ctx->withCommand('cmd-A', function () use ($ctx, &$observed): void {
        $observed = $ctx->currentCommandId();
    });

    expect($observed)->toBe('cmd-A')
        ->and($ctx->currentCommandId())->toBeNull();
});

it('records appended events as the next causation_id within the same command scope', function (): void {
    $ctx = new CausationContext;
    $first = null;
    $afterFirst = null;
    $afterSecond = null;

    $ctx->withCommand('cmd-A', function () use ($ctx, &$first, &$afterFirst, &$afterSecond): void {
        $first = $ctx->currentCausationId();
        $ctx->recordAppendedEvent('evt-1');
        $afterFirst = $ctx->currentCausationId();
        $ctx->recordAppendedEvent('evt-2');
        $afterSecond = $ctx->currentCausationId();
    });

    expect($first)->toBeNull()
        ->and($afterFirst)->toBe('evt-1')
        ->and($afterSecond)->toBe('evt-2')
        ->and($ctx->currentCausationId())->toBeNull();
});

it('isolates last-event between nested command scopes and restores the outer scope on exit', function (): void {
    $ctx = new CausationContext;

    $afterChildExit = null;

    $ctx->withCommand('cmd-OUTER', function () use ($ctx, &$afterChildExit): void {
        $ctx->recordAppendedEvent('outer-evt-1');

        $ctx->withCommand('cmd-INNER', function () use ($ctx): void {
            // inner scope sees a fresh null causation_id
            expect($ctx->currentCausationId())->toBeNull();
            $ctx->recordAppendedEvent('inner-evt-1');
            expect($ctx->currentCausationId())->toBe('inner-evt-1');
        });

        $afterChildExit = $ctx->currentCausationId();
    });

    expect($afterChildExit)->toBe('outer-evt-1');
});

it('restores outer scope when an inner closure throws (try/finally)', function (): void {
    $ctx = new CausationContext;

    $ctx->withCorrelation('corr-OUTER', function () use ($ctx): void {
        $ctx->withCommand('cmd-OUTER', function () use ($ctx): void {
            $ctx->recordAppendedEvent('outer-evt-1');

            try {
                $ctx->withCommand('cmd-INNER', function (): void {
                    throw new RuntimeException('inner boom');
                });
                expect(false)->toBeTrue('expected inner throw');
            } catch (RuntimeException $e) {
                expect($e->getMessage())->toBe('inner boom');
            }

            expect($ctx->currentCommandId())->toBe('cmd-OUTER')
                ->and($ctx->currentCausationId())->toBe('outer-evt-1')
                ->and($ctx->currentCorrelationId())->toBe('corr-OUTER');
        });
    });

    expect($ctx->currentCorrelationId())->toBeNull()
        ->and($ctx->currentCommandId())->toBeNull();
});

it('throws LogicException on exitCorrelation underflow', function (): void {
    $ctx = new CausationContext;

    expect(fn () => $ctx->exitCorrelation())->toThrow(LogicException::class);
});

it('throws LogicException on exitCommand underflow', function (): void {
    $ctx = new CausationContext;

    expect(fn () => $ctx->exitCommand())->toThrow(LogicException::class);
});

it('recordAppendedEvent is a no-op outside a command scope', function (): void {
    $ctx = new CausationContext;

    $ctx->recordAppendedEvent('evt-1'); // must not throw

    expect($ctx->currentCausationId())->toBeNull();
});
