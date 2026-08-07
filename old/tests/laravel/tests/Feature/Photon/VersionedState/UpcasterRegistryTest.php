<?php

declare(strict_types=1);

use Init\Photon\VersionedState\Exceptions\DuplicateUpcasterException;
use Init\Photon\VersionedState\Exceptions\MissingUpcasterException;
use Init\Photon\VersionedState\Upcaster;
use Init\Photon\VersionedState\UpcasterRegistry;

function upcasterFor(callable $fn): Upcaster
{
    return new class($fn) implements Upcaster
    {
        public function __construct(private $fn) {}

        public function upcast(array $payload, int $fromVersion): array
        {
            return ($this->fn)($payload, $fromVersion);
        }
    };
}

it('passes through when fromVersion equals toVersion', function (): void {
    $registry = new UpcasterRegistry;

    $payload = ['x' => 1];
    expect($registry->upcast('any.event', $payload, 3, 3))->toBe($payload);
});

it('applies a single hop', function (): void {
    $registry = new UpcasterRegistry;
    $registry->register('profile.created', 1, upcasterFor(function (array $p): array {
        $p['display_name'] = $p['name'];
        unset($p['name']);

        return $p;
    }));

    expect($registry->upcast('profile.created', ['name' => 'Ada'], 1, 2))
        ->toBe(['display_name' => 'Ada']);
});

it('chains multi-hop in registration-order', function (): void {
    $registry = new UpcasterRegistry;
    $registry->register('profile.created', 1, upcasterFor(fn (array $p) => ['v2_from' => $p['v1_from'] ?? null]));
    $registry->register('profile.created', 2, upcasterFor(fn (array $p) => ['v3_from' => $p['v2_from']]));

    expect($registry->upcast('profile.created', ['v1_from' => 'A'], 1, 3))
        ->toBe(['v3_from' => 'A']);
});

it('passes the correct fromVersion to each hop', function (): void {
    $registry = new UpcasterRegistry;
    $seen = [];
    $registry->register('e', 1, upcasterFor(function (array $p, int $from) use (&$seen) {
        $seen[] = $from;

        return $p;
    }));
    $registry->register('e', 2, upcasterFor(function (array $p, int $from) use (&$seen) {
        $seen[] = $from;

        return $p;
    }));

    $registry->upcast('e', [], 1, 3);
    expect($seen)->toBe([1, 2]);
});

it('throws MissingUpcasterException naming the exact missing hop', function (): void {
    $registry = new UpcasterRegistry;
    $registry->register('e', 2, upcasterFor(fn (array $p) => $p));

    expect(fn () => $registry->upcast('e', [], 1, 3))
        ->toThrow(MissingUpcasterException::class, 'event_type "e" hop 1 -> 2');
});

it('refuses to downcast when stored > target', function (): void {
    $registry = new UpcasterRegistry;

    expect(fn () => $registry->upcast('e', [], 5, 3))
        ->toThrow(MissingUpcasterException::class, 'Downcasting is not supported');
});

it('throws DuplicateUpcasterException on second registration of same slot', function (): void {
    $registry = new UpcasterRegistry;
    $registry->register('e', 1, upcasterFor(fn (array $p) => $p));

    expect(fn () => $registry->register('e', 1, upcasterFor(fn (array $p) => $p)))
        ->toThrow(DuplicateUpcasterException::class, 'fromVersion=1');
});

it('hasHop reflects registration state', function (): void {
    $registry = new UpcasterRegistry;
    $registry->register('e', 1, upcasterFor(fn (array $p) => $p));

    expect($registry->hasHop('e', 1))->toBeTrue()
        ->and($registry->hasHop('e', 2))->toBeFalse()
        ->and($registry->hasHop('other', 1))->toBeFalse();
});
