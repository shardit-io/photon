<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Init\Photon\VersionedState\Exceptions\MissingUpcasterException;
use Init\Photon\VersionedState\Upcaster;
use Init\Photon\VersionedState\UpcasterRegistry;

/**
 * Foundation regression coverage for the upcaster chain composition
 * (v1 → v2 → v3) and the registry's downcast-forbidden / missing-hop guards.
 *
 * The registry's API (register(eventType, fromVersion, upcaster) +
 * upcast(eventType, payload, from, to)) is composed in series — each hop sees
 * the payload produced by the previous hop, NOT the original.
 */
it('chains v1→v2→v3 upcasters and yields the final payload shape', function (): void {
    $registry = new UpcasterRegistry;
    $eventType = 'profile.created.v3-fixture.'.Str::uuid7();

    $registry->register($eventType, 1, new class implements Upcaster
    {
        public function upcast(array $payload, int $fromVersion): array
        {
            // v1 → v2: derive slug from name.
            $payload['slug'] = Str::slug((string) ($payload['name'] ?? ''));

            return $payload;
        }
    });

    $registry->register($eventType, 2, new class implements Upcaster
    {
        public function upcast(array $payload, int $fromVersion): array
        {
            // v2 → v3: rename `name` → `displayName` and drop legacy key.
            $payload['displayName'] = $payload['name'] ?? '';
            unset($payload['name']);

            return $payload;
        }
    });

    // Inspect intermediate hops to pin chaining semantics, NOT just the end state.
    $afterFirstHop = $registry->upcast($eventType, ['name' => 'Ada Lovelace'], fromVersion: 1, toVersion: 2);
    expect($afterFirstHop)->toBe(['name' => 'Ada Lovelace', 'slug' => 'ada-lovelace']);

    $final = $registry->upcast($eventType, ['name' => 'Ada Lovelace'], fromVersion: 1, toVersion: 3);
    expect($final)->toBe(['slug' => 'ada-lovelace', 'displayName' => 'Ada Lovelace']);
});

it('returns the payload untouched when fromVersion === toVersion', function (): void {
    $registry = new UpcasterRegistry;
    $eventType = 'noop.fixture.'.Str::uuid7();

    $payload = ['anything' => 'goes'];
    expect($registry->upcast($eventType, $payload, fromVersion: 3, toVersion: 3))->toBe($payload);
});

it('refuses to downcast (fromVersion > toVersion)', function (): void {
    $registry = new UpcasterRegistry;
    $eventType = 'downcast.fixture.'.Str::uuid7();

    expect(static fn () => $registry->upcast($eventType, [], fromVersion: 3, toVersion: 1))
        ->toThrow(MissingUpcasterException::class);
});

it('throws MissingUpcasterException when the chain is broken mid-way', function (): void {
    $registry = new UpcasterRegistry;
    $eventType = 'broken.chain.'.Str::uuid7();

    // Only v1→v2 registered; v2→v3 hop is missing.
    $registry->register($eventType, 1, new class implements Upcaster
    {
        public function upcast(array $payload, int $fromVersion): array
        {
            return $payload + ['hop1' => true];
        }
    });

    expect(static fn () => $registry->upcast($eventType, ['name' => 'X'], fromVersion: 1, toVersion: 3))
        ->toThrow(MissingUpcasterException::class);
});
