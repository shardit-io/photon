<?php

declare(strict_types=1);

use Tests\Feature\Photon\VersionedState\Fixtures\CreateProfile;

it('defaults expectedAggregateVersion to null (new aggregate)', function (): void {
    $cmd = new CreateProfile('p-1', 'Acme');
    expect($cmd->expectedAggregateVersion)->toBeNull();
});

it('preserves an explicit expectedAggregateVersion of zero', function (): void {
    $cmd = new CreateProfile('p-1', 'Acme', expectedAggregateVersion: 0);
    expect($cmd->expectedAggregateVersion)->toBe(0);
});

it('preserves an explicit non-zero expectedAggregateVersion', function (): void {
    $cmd = new CreateProfile('p-1', 'Acme', expectedAggregateVersion: 5);
    expect($cmd->expectedAggregateVersion)->toBe(5);
});

it('rejects a negative expectedAggregateVersion', function (): void {
    new CreateProfile('p-1', 'Acme', expectedAggregateVersion: -1);
})->throws(InvalidArgumentException::class);
