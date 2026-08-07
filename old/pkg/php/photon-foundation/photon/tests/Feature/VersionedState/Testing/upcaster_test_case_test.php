<?php

declare(strict_types=1);

use Init\Photon\VersionedState\Testing\UpcasterTestCase;
use Init\Photon\VersionedState\Upcaster;
use PHPUnit\Framework\AssertionFailedError;

uses(UpcasterTestCase::class);

final class RenamesNameToDisplayNameUpcaster implements Upcaster
{
    public function upcast(array $payload, int $fromVersion): array
    {
        $payload['displayName'] = $payload['name'] ?? '';
        unset($payload['name']);

        return $payload;
    }
}

it('passes when the upcaster produces the expected payload', function (): void {
    $this->assertUpcasts(
        upcaster: new RenamesNameToDisplayNameUpcaster,
        fromVersion: 1,
        input: ['profileId' => 'p1', 'name' => 'Ada'],
        expected: ['profileId' => 'p1', 'displayName' => 'Ada'],
    );
});

it('fails with a diff when the upcaster output diverges', function (): void {
    expect(fn () => $this->assertUpcasts(
        upcaster: new RenamesNameToDisplayNameUpcaster,
        fromVersion: 1,
        input: ['profileId' => 'p1', 'name' => 'Ada'],
        expected: ['profileId' => 'p1', 'displayName' => 'WRONG'],
    ))->toThrow(AssertionFailedError::class);
});
