<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Closure;
use LogicException;

/**
 * Process-scoped stack tracking the active correlation_id, command_id and the
 * id of the last event appended in the current command scope (used as the
 * causation_id of the next event in the same scope).
 *
 * Mirrors ProjectorContext / ReplayContext semantics — stack-counter +
 * try/finally guarantees in the closure-form helpers, LogicException on
 * underflow. Resolved as a Laravel singleton from RootServiceProvider so
 * EventStore + CommandBus + middleware read/write the same instance.
 *
 * The "last event id" is reset on entry to a fresh command scope so the very
 * first appended event in a command gets causation_id=null (it has no causing
 * event); subsequent appends in the same command receive the previous
 * appended event id as their causation parent. Nested scopes save/restore the
 * outer scope's last-event so siblings emitted in the outer handler after a
 * nested dispatch still see the correct chain.
 */
final class CausationContext
{
    /** @var list<string> */
    private array $correlationStack = [];

    /** @var list<string> */
    private array $commandStack = [];

    /** @var list<?string> */
    private array $lastEventStack = [];

    /** @var list<?string> */
    private array $descendantRecordedEventStack = [];

    /** @var list<?string> */
    private array $actorStack = [];

    private ?string $latestRecordedEventId = null;

    public function currentCorrelationId(): ?string
    {
        $top = end($this->correlationStack);

        return $top === false ? null : $top;
    }

    public function currentCommandId(): ?string
    {
        $top = end($this->commandStack);

        return $top === false ? null : $top;
    }

    public function currentCausationId(): ?string
    {
        if ($this->lastEventStack === []) {
            return null;
        }

        return $this->lastEventStack[array_key_last($this->lastEventStack)];
    }

    public function currentActor(): ?string
    {
        if ($this->actorStack === []) {
            return null;
        }

        return $this->actorStack[array_key_last($this->actorStack)];
    }

    public function lastRecordedEventId(): ?string
    {
        if ($this->lastEventStack !== []) {
            return $this->lastEventStack[array_key_last($this->lastEventStack)];
        }

        return $this->latestRecordedEventId;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function withCorrelation(string $correlationId, Closure $work): mixed
    {
        $this->enterCorrelation($correlationId);

        try {
            return $work();
        } finally {
            $this->exitCorrelation();
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function withCommand(string $commandId, Closure $work, ?string $actor = null): mixed
    {
        $this->enterCommand($commandId, $actor);

        try {
            return $work();
        } finally {
            $this->exitCommand();
        }
    }

    public function enterCorrelation(string $correlationId): void
    {
        $this->correlationStack[] = $correlationId;
    }

    public function exitCorrelation(): void
    {
        if ($this->correlationStack === []) {
            throw new LogicException(
                'CausationContext::exitCorrelation() called without a matching enterCorrelation() — '
                .'correlation scopes must be paired in try/finally.'
            );
        }

        array_pop($this->correlationStack);
    }

    public function enterCommand(string $commandId, ?string $actor = null): void
    {
        $this->commandStack[] = $commandId;
        $this->lastEventStack[] = null;
        $this->descendantRecordedEventStack[] = null;
        $this->actorStack[] = $actor ?? $this->currentActor();
    }

    public function exitCommand(): void
    {
        if ($this->commandStack === []) {
            throw new LogicException(
                'CausationContext::exitCommand() called without a matching enterCommand() — '
                .'command scopes must be paired in try/finally.'
            );
        }

        array_pop($this->commandStack);
        $lastEventId = array_pop($this->lastEventStack);
        $descendantRecordedEventId = array_pop($this->descendantRecordedEventStack);
        array_pop($this->actorStack);

        $exportedEventId = $this->normalizeEventId($lastEventId)
            ?? $this->normalizeEventId($descendantRecordedEventId);

        $this->latestRecordedEventId = $exportedEventId;

        if ($this->descendantRecordedEventStack !== []) {
            $this->descendantRecordedEventStack[array_key_last($this->descendantRecordedEventStack)] = $exportedEventId;
        }
    }

    /**
     * Record the id of an event just appended inside the current command
     * scope. Subsequent appends in the same scope will pick this id up as
     * their causation_id. No-op when called outside a command scope (e.g.
     * direct EventStore::append() from a test or maintenance script).
     */
    public function recordAppendedEvent(string $eventId): void
    {
        $this->latestRecordedEventId = $eventId;

        if ($this->lastEventStack === []) {
            return;
        }

        $this->lastEventStack[array_key_last($this->lastEventStack)] = $eventId;
    }

    private function normalizeEventId(?string $eventId): ?string
    {
        if (! is_string($eventId)) {
            return null;
        }

        return trim($eventId) !== '' ? $eventId : null;
    }
}
