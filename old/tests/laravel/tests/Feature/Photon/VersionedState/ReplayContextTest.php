<?php

declare(strict_types=1);

use Init\Photon\VersionedState\Exceptions\SideEffectDuringReplayException;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

it('exposes the replay safety and saga symbols', function (): void {
    expect(class_exists(ReplayContext::class))->toBeTrue()
        ->and(class_exists(AssertNoSideEffectsDuringReplay::class))->toBeTrue()
        ->and(class_exists(SideEffectDuringReplayException::class))->toBeTrue()
        ->and(class_exists(Saga::class))->toBeTrue();
});

it('isReplaying() is false outside any replay scope', function (): void {
    /** @var ReplayContext $ctx */
    $ctx = app(ReplayContext::class);

    expect($ctx->isReplaying())->toBeFalse();
});

it('startReplay/stopReplay toggles the flag and pairs cleanly', function (): void {
    $ctx = app(ReplayContext::class);

    $ctx->startReplay();
    try {
        expect($ctx->isReplaying())->toBeTrue();
    } finally {
        $ctx->stopReplay();
    }

    expect($ctx->isReplaying())->toBeFalse();
});

it('replaying(Closure) opens and closes the scope', function (): void {
    $ctx = app(ReplayContext::class);
    $sawReplay = false;

    $result = $ctx->replaying(function () use ($ctx, &$sawReplay): int {
        $sawReplay = $ctx->isReplaying();

        return 42;
    });

    expect($result)->toBe(42)
        ->and($sawReplay)->toBeTrue()
        ->and($ctx->isReplaying())->toBeFalse();
});

// Phase 2.10 ADR regression: a projector exception during replay MUST NOT
// leak the replay flag stuck true.
it('flag is reset after exception during replay (try/finally guarantee)', function (): void {
    $ctx = app(ReplayContext::class);

    expect(fn () => $ctx->replaying(function (): void {
        throw new RuntimeException('projector blew up mid-replay');
    }))->toThrow(RuntimeException::class, 'projector blew up mid-replay');

    expect($ctx->isReplaying())->toBeFalse();
});

it('manual startReplay/stopReplay survives exception in body via try/finally', function (): void {
    $ctx = app(ReplayContext::class);

    try {
        $ctx->startReplay();
        try {
            throw new RuntimeException('boom');
        } finally {
            $ctx->stopReplay();
        }
    } catch (RuntimeException) {
        // swallowed — what we care about is the flag below
    }

    expect($ctx->isReplaying())->toBeFalse();
});

it('nested replaying scopes are exception-safe — inner throw, outer still active', function (): void {
    $ctx = app(ReplayContext::class);

    $ctx->replaying(function () use ($ctx): void {
        expect($ctx->isReplaying())->toBeTrue();

        try {
            $ctx->replaying(function () use ($ctx): void {
                expect($ctx->isReplaying())->toBeTrue();
                throw new RuntimeException('inner');
            });
        } catch (RuntimeException) {
            // inner finally already ran
        }

        expect($ctx->isReplaying())->toBeTrue();
    });

    expect($ctx->isReplaying())->toBeFalse();
});

it('stopReplay without matching startReplay throws LogicException (no silent clamp)', function (): void {
    $ctx = app(ReplayContext::class);

    expect($ctx->isReplaying())->toBeFalse();

    expect(fn () => $ctx->stopReplay())->toThrow(LogicException::class);

    expect($ctx->isReplaying())->toBeFalse();
});

it('façade and underlying ProjectorContext share state in both directions', function (): void {
    /** @var ReplayContext $replay */
    $replay = app(ReplayContext::class);
    /** @var ProjectorContext $projector */
    $projector = app(ProjectorContext::class);

    $projector->replaying(function () use ($replay, $projector): void {
        expect($replay->isReplaying())->toBeTrue()
            ->and($projector->isReplaying())->toBeTrue();
    });

    $replay->replaying(function () use ($replay, $projector): void {
        expect($projector->isReplaying())->toBeTrue()
            ->and($replay->isReplaying())->toBeTrue();
    });
});

it('AssertNoSideEffectsDuringReplay::assert is a no-op outside replay', function (): void {
    AssertNoSideEffectsDuringReplay::assert('outside replay');
    expect(true)->toBeTrue();
});

it('AssertNoSideEffectsDuringReplay::assert throws inside replay', function (): void {
    $ctx = app(ReplayContext::class);

    expect(fn () => $ctx->replaying(function (): void {
        AssertNoSideEffectsDuringReplay::assert('writing to projection');
    }))->toThrow(SideEffectDuringReplayException::class);

    expect($ctx->isReplaying())->toBeFalse();
});

it('Projector::isReplaying() reader matches the underlying flag', function (): void {
    $projector = new class extends Projector
    {
        public function probe(): bool
        {
            return $this->isReplaying();
        }
    };

    $ctx = app(ReplayContext::class);

    expect($projector->probe())->toBeFalse();

    $ctx->replaying(function () use ($projector): void {
        expect($projector->probe())->toBeTrue();
    });

    expect($projector->probe())->toBeFalse();
});

it('Saga workflows can short-circuit during replay and run live otherwise', function (): void {
    $saga = new class extends Saga
    {
        public int $sideEffects = 0;

        public function run(WorkflowContext $context, SagaStart $start): void
        {
            if (app(ReplayContext::class)->isReplaying()) {
                return;
            }

            $this->sideEffects++;
        }
    };

    $event = new class extends \Init\Photon\VersionedState\Event
    {
        public static function schemaVersion(): int
        {
            return 1;
        }
    };
    $start = new SagaStart($event, 'orders', 'order-1', 1);
    $context = new WorkflowContext('corr-1', 'cmd-1');

    $saga->run($context, $start);
    expect($saga->sideEffects)->toBe(1);

    app(ReplayContext::class)->replaying(function () use ($context, $saga, $start): void {
        $saga->run($context, $start);
    });

    expect($saga->sideEffects)->toBe(1);
});
