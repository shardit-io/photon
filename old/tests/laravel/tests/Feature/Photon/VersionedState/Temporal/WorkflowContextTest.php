<?php

declare(strict_types=1);

use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

it('exposes the four mandatory fields', function (): void {
    $ctx = new WorkflowContext('corr-1', 'cmd-2', 'evt-3', 'user:42');

    expect($ctx->correlationId)->toBe('corr-1')
        ->and($ctx->commandId)->toBe('cmd-2')
        ->and($ctx->parentEventId)->toBe('evt-3')
        ->and($ctx->actor)->toBe('user:42');
});

it('returns null when no scope is active', function (): void {
    expect(WorkflowContext::current())->toBeNull();
});

it('exposes ctx as current() inside scope and clears it on exit', function (): void {
    $ctx = new WorkflowContext('corr-A', 'cmd-A');
    $observed = null;

    $result = WorkflowContext::scope($ctx, function () use (&$observed) {
        $observed = WorkflowContext::current();

        return 'returned';
    });

    expect($observed)->toBe($ctx)
        ->and($result)->toBe('returned')
        ->and(WorkflowContext::current())->toBeNull();
});

it('restores the prior frame when scope() throws', function (): void {
    $outer = new WorkflowContext('corr-outer', 'cmd-outer');
    $inner = new WorkflowContext('corr-inner', 'cmd-inner');

    $caught = null;
    try {
        WorkflowContext::scope($outer, function () use ($inner): void {
            WorkflowContext::scope($inner, function (): void {
                throw new RuntimeException('boom');
            });
        });
    } catch (\Throwable $e) {
        $caught = $e;
    }

    expect($caught)->toBeInstanceOf(RuntimeException::class)
        ->and(WorkflowContext::current())->toBeNull();
});

it('seeds CausationContext correlation+command inside scope', function (): void {
    /** @var CausationContext $causation */
    $causation = app(CausationContext::class);
    $ctx = new WorkflowContext('corr-X', 'cmd-Y');

    $observedCorr = null;
    $observedCmd = null;

    WorkflowContext::scope($ctx, function () use ($causation, &$observedCorr, &$observedCmd): void {
        $observedCorr = $causation->currentCorrelationId();
        $observedCmd = $causation->currentCommandId();
    });

    expect($observedCorr)->toBe('corr-X')
        ->and($observedCmd)->toBe('cmd-Y')
        ->and($causation->currentCorrelationId())->toBeNull()
        ->and($causation->currentCommandId())->toBeNull();
});

it('currentCausation exposes the same instance scope() seeded — pinned on the stack frame', function (): void {
    /** @var CausationContext $bound */
    $bound = app(CausationContext::class);
    $ctx = new WorkflowContext('corr-S', 'cmd-S');

    $observed = null;
    WorkflowContext::scope($ctx, function () use (&$observed): void {
        $observed = WorkflowContext::currentCausation();
    });

    expect($observed)->toBe($bound)
        ->and(WorkflowContext::currentCausation())->toBeNull();
});

it('WorkflowContextStack::assertEmpty throws and resets when a frame leaks', function (): void {
    \Init\Photon\VersionedState\Temporal\WorkflowContextStack::push(
        new WorkflowContext('corr-leaked', 'cmd-leaked'),
        new CausationContext,
    );

    try {
        \Init\Photon\VersionedState\Temporal\WorkflowContextStack::assertEmpty();
        $this->fail('assertEmpty() should have thrown on a leaked frame');
    } catch (\LogicException $e) {
        expect($e->getMessage())->toContain('corr-leaked')
            ->and(WorkflowContext::current())->toBeNull(); // stack reset
    }
});

it('toCausation exposes the triad as an array', function (): void {
    $ctx = new WorkflowContext('c', 'd', 'e', 'a');

    expect($ctx->toCausation())->toBe([
        'correlation_id' => 'c',
        'command_id' => 'd',
        'parent_event_id' => 'e',
        'actor' => 'a',
    ]);
});

it('rejects empty or whitespace-only correlation_id', function (string $bad): void {
    new WorkflowContext($bad, 'cmd-1');
})->throws(InvalidArgumentException::class, 'correlationId')->with([
    'empty' => [''],
    'spaces' => ['   '],
    'tab/newline' => ["\t\n"],
]);

it('rejects empty or whitespace-only command_id', function (string $bad): void {
    new WorkflowContext('corr-1', $bad);
})->throws(InvalidArgumentException::class, 'commandId')->with([
    'empty' => [''],
    'spaces' => ['   '],
]);

it('rejects empty parent_event_id but allows null', function (): void {
    expect(new WorkflowContext('corr-1', 'cmd-1', null))->toBeInstanceOf(WorkflowContext::class);

    new WorkflowContext('corr-1', 'cmd-1', '');
})->throws(InvalidArgumentException::class, 'parentEventId');

it('rejects empty actor but allows null', function (): void {
    expect(new WorkflowContext('corr-1', 'cmd-1', null, null))->toBeInstanceOf(WorkflowContext::class);

    new WorkflowContext('corr-1', 'cmd-1', null, '   ');
})->throws(InvalidArgumentException::class, 'actor');
