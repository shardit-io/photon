<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use Carbon\Carbon;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Frozen wall-clock for ES tests.
 *
 * Pairs a deterministic DateTimeImmutable "now" with Carbon::setTestNow so
 * EventStore::append's recordedAt fallback (which uses
 * `new DateTimeImmutable('now')` indirectly via DB defaults / Carbon helpers)
 * lands on the same instant as the synthetic envelope timestamps.
 *
 * Lifetime: scoped to the surrounding test instance — `release()` clears
 * Carbon::setTestNow so leaking state into a sibling test is not possible.
 */
final class TestClock
{
    public function __construct(public readonly DateTimeImmutable $now) {}

    public static function freeze(string|DateTimeImmutable $now): self
    {
        $instant = $now instanceof DateTimeImmutable
            ? $now->setTimezone(new DateTimeZone('UTC'))
            : new DateTimeImmutable($now, new DateTimeZone('UTC'));

        Carbon::setTestNow(Carbon::instance($instant));

        return new self($instant);
    }

    public function release(): void
    {
        Carbon::setTestNow();
    }
}
